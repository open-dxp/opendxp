<?php

declare(strict_types=1);

/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Tests\Feature\Tool;

use Monolog\Handler\TestHandler;
use OpenDxp\Security\User\User as SecurityUser;
use OpenDxp\Test\Factory\DataObjectFolderFactory;
use OpenDxp\Test\Factory\DocumentFolderFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tool\Authentication;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorToken;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

it('signs in a user whose access is restricted to a workspace', function () {
    $objects = DataObjectFolderFactory::createOne();
    $documents = DocumentFolderFactory::createOne();
    // An administrator carries no workspace, so the restrictions would never be unserialized.
    $user = UserFactory::new()
        ->withPermissions(
            'objects',
            'documents',
        )
        ->withObjectWorkspace($objects, 'list', 'view')
        ->withDocumentWorkspace($documents, 'list', 'view')
        ->create();
    $securityUser = new SecurityUser($user);
    $token = new PostAuthenticationToken(
        $securityUser,
        'opendxp_admin',
        $securityUser->getRoles(),
    );
    $request = requestWithAdminToken(serialize($token));

    $signedIn = Authentication::authenticateSession($request);

    expect($signedIn)
        ->getId()
        ->toBe($user->getId());
});

it('signs no one in for a token it cannot unserialize', function (string $token) {
    $request = requestWithAdminToken($token);

    $signedIn = Authentication::authenticateSession($request);

    expect($signedIn)->toBeNull();
})->with([
    'a token that is no serialized data' => ['this is not a valid serialized payload at all'],
    'a token naming a class that does not exist' => ['O:34:"Totally\Nonexistent\FakeClassXyz":0:{}'],
]);

it('signs no one in who still has to enter the second factor', function () {
    $securityUser = new SecurityUser(UserFactory::createOne());
    $token = new TwoFactorToken(
        new PostAuthenticationToken($securityUser, 'opendxp_admin', $securityUser->getRoles()),
        null,
        'opendxp_admin',
        ['google'],
    );
    $request = requestWithAdminToken(serialize($token));

    expect(Authentication::authenticateSession($request))->toBeNull();
});

it('signs no one in and logs a warning for a broken token', function () {
    $handler = new TestHandler();
    Container::get('monolog.logger.opendxp')->pushHandler($handler);
    $securityUser = new SecurityUser(UserFactory::createOne());
    $token = new PostAuthenticationToken(
        $securityUser,
        'opendxp_admin',
        $securityUser->getRoles(),
    );
    $request = requestWithAdminToken(substr(serialize($token), 0, -10));

    $signedIn = Authentication::authenticateSession($request);

    expect($signedIn)
        ->toBeNull()
        ->and($handler->hasWarning('Failed to unserialize the security token from the session.'))
        ->toBeTrue();
});
