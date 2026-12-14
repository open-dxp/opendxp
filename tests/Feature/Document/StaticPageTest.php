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

use OpenDxp\Document\StaticPageGenerator;
use OpenDxp\Model\Document\Page;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\SiteFactory;
use OpenDxp\Test\Settings;
use OpenDxp\TestFoundation\Browser;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tests\Application\Controller\DocumentController;
use OpenDxp\Tool\Storage;

function createStaticPage(array $attributes = []): Page
{
    return DocumentPageFactory::createOne([
        'controller' => DocumentController::class . '::titleAction',
        'title' => 'Static',
        'staticGeneratorEnabled' => true,
        ...$attributes,
    ]);
}

function getStaticPagePath(Page $page): string
{
    return Container::get(StaticPageGenerator::class)->getStoragePath($page);
}

function visitAsBrowser(string $uri): void
{
    Browser::start()->get($uri, ['headers' => ['Accept' => 'text/html']]);
}

afterEach(function () {
    Storage::get('document_static')->deleteDirectory('/');
});

it('stores the static page of a request without a query', function () {
    $page = createStaticPage();

    visitAsBrowser($page->getFullPath());

    expect(Storage::get('document_static')->read(getStaticPagePath($page)))->toBe('Static');
});

it('stores no static page of a request with a query', function () {
    $page = createStaticPage();

    visitAsBrowser($page->getFullPath() . '?q=<script>');

    expect(Storage::get('document_static')->fileExists(getStaticPagePath($page)))->toBeFalse();
});

it('serves no static page of a site on another domain', function () {
    Settings::override(['documents' => ['static_page_router' => ['enabled' => true]]]);
    $root = DocumentPageFactory::createOne();
    SiteFactory::new()->withRoot($root)->withDomains(['www.shop.test'])->create();
    $page = createStaticPage(['parentId' => $root->getId()]);
    Container::get(StaticPageGenerator::class)->generate($page);

    $response = Browser::start()
        ->get($page->getRealFullPath(), ['headers' => ['Accept' => 'text/html']])
        ->client()
        ->getResponse();

    expect($response->getStatusCode())->toBe(404);
});
