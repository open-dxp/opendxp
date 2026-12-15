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

namespace OpenDxp\Tests\Feature\Console;

use OpenDxp;
use OpenDxp\Console\Application;
use OpenDxp\Model\User;
use OpenDxp\Test\Factory\UserFactory;
use Symfony\Component\Console\Tester\CommandTester;

function resetTwoFactorAuthentication(string $user): CommandTester
{
    $application = new Application(OpenDxp::getKernel());
    $tester = new CommandTester($application->find('opendxp:user:reset-2fa'));
    $tester->execute(['user' => $user]);

    return $tester;
}

function createUserWithTwoFactorAuthentication(): User
{
    return UserFactory::createOne([
        'twoFactorAuthentication' => [
            'required' => true,
            'enabled' => true,
            'secret' => 'JBSWY3DPEHPK3PXP',
            'type' => 'google',
        ],
    ]);
}

it('resets the two-factor authentication of a user', function (callable $identify) {
    $user = createUserWithTwoFactorAuthentication();

    $tester = resetTwoFactorAuthentication($identify($user));

    expect($tester->getStatusCode())->toBe(0)
        ->and($tester->getDisplay())
        ->toContain('Two-factor authentication for user ' . $user->getName() . ' reset successfully.')
        ->and(User::getByName($user->getName())->getTwoFactorAuthentication())->toBe([
            'required' => true,
            'enabled' => false,
            'secret' => '',
            'type' => 'google',
        ]);
})->with([
    'by name' => [fn (User $user): string => $user->getName()],
    'by id' => [fn (User $user): string => (string) $user->getId()],
]);

it('fails for an unknown user', function () {
    $user = createUserWithTwoFactorAuthentication();

    $tester = resetTwoFactorAuthentication('unknown-user');

    expect($tester->getStatusCode())->toBe(1)
        ->and($tester->getDisplay())->toContain('User with name/ID unknown-user could not be found.')
        ->and(User::getByName($user->getName())->getTwoFactorAuthentication('enabled'))->toBeTrue();
});
