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

namespace OpenDxp\Tests\Feature\Document;

use OpenDxp\Model\Document\Page;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\SiteFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\Tests\Application\Controller\DocumentController;

function createTitledPage(string $title, array $attributes = []): Page
{
    return DocumentPageFactory::createOne([
        'controller' => DocumentController::class . '::titleAction',
        'title' => $title,
        ...$attributes,
    ]);
}

it('serves no page of a site on another domain for a preview without login', function () {
    $root = DocumentPageFactory::createOne();
    SiteFactory::new()->withRoot($root)->withDomains(['www.shop.test'])->create();
    $page = createTitledPage('Shop', ['parentId' => $root->getId()]);

    expect(answerTo($page->getFullPath() . '?opendxp_preview=1')->getStatusCode())->toBe(404);
});

it('shows a page of a site on another domain in the preview of a backend user', function () {
    $root = DocumentPageFactory::createOne();
    SiteFactory::new()->withRoot($root)->withDomains(['www.shop.test'])->create();
    $page = createTitledPage('Shop', ['parentId' => $root->getId()]);

    signInBackendUser(UserFactory::new()->admin()->create());

    expect(answerTo($page->getFullPath() . '?opendxp_preview=1')->getContent())->toBe('Shop');
});

it('shows no public version of another page', function () {
    $page = createTitledPage('Page');
    $other = createTitledPage('Other');
    $version = $other->saveVersion()->setPublic(true);
    $version->save();

    $response = answerTo(sprintf('%s?v=%d', $page->getFullPath(), $version->getId()));

    expect($response->getContent())->toContain('Page')->not->toContain('Other');
});

it('shows an unpublished page to a user who may view it', function () {
    $page = createTitledPage('Draft', ['published' => false]);
    $user = UserFactory::new()
        ->withPermissions('documents')
        ->withDocumentWorkspace($page, 'list', 'view')
        ->create();

    signInBackendUser($user);

    expect(answerTo($page->getFullPath() . '?opendxp_preview=1')->getContent())->toBe('Draft');
});

it('denies an unpublished page to a user without view permission', function () {
    $page = createTitledPage('Draft', ['published' => false]);
    $user = UserFactory::new()->withPermissions('documents')->create();

    signInBackendUser($user);

    expect(answerTo($page->getFullPath() . '?opendxp_preview=1')->getStatusCode())->toBe(403);
});

it('shows a version of a page to a user who may see its versions', function () {
    $page = createTitledPage('Published');
    $version = $page->setTitle('Draft')->saveVersion();
    $user = UserFactory::new()
        ->withPermissions('documents')
        ->withDocumentWorkspace($page, 'list', 'view', 'versions')
        ->create();

    signInBackendUser($user);

    expect(answerTo(sprintf('%s?opendxp_version=%d', $page->getFullPath(), $version->getId()))->getContent())
        ->toBe('Draft');
});

it('denies a version to a user without versions permission', function () {
    $page = createTitledPage('Page');
    $version = $page->saveVersion();
    $user = UserFactory::new()
        ->withPermissions('documents')
        ->withDocumentWorkspace($page, 'list', 'view')
        ->create();

    signInBackendUser($user);

    expect(answerTo(sprintf('%s?opendxp_version=%d', $page->getFullPath(), $version->getId()))->getStatusCode())
        ->toBe(403);
});

it('denies a version of another page', function () {
    $page = createTitledPage('Page');
    $version = createTitledPage('Other')->saveVersion();
    $user = UserFactory::new()
        ->withPermissions('documents')
        ->withDocumentWorkspace($page, 'list', 'view', 'versions')
        ->create();

    signInBackendUser($user);

    expect(answerTo(sprintf('%s?opendxp_version=%d', $page->getFullPath(), $version->getId()))->getStatusCode())
        ->toBe(403);
});
