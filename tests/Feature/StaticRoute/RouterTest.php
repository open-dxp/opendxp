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

namespace OpenDxp\Tests\Feature\StaticRoute;

use OpenDxp\Bundle\StaticRoutesBundle\Routing\Staticroute\Router;
use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Event\DocumentEvents;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\SiteFactory;
use OpenDxp\Test\Factory\StaticRouteFactory;
use OpenDxp\TestFoundation\Container;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

it('generates links when loading its routes leads back into the router', function () {
    StaticRouteFactory::new()
        ->withPattern('@^/news/(.*)$@', '/news/%id')
        ->create(['name' => 'news_detail']);
    // Loading this route loads its site, and with it the root page of the site.
    $site = SiteFactory::new()
        ->withRoot(DocumentPageFactory::createOne())
        ->create();
    StaticRouteFactory::new()
        ->withPattern('@^/shop/(.*)$@', '/shop/%id')
        ->create(['name' => 'shop_detail', 'siteId' => [$site->getId()]]);
    RuntimeCache::clear();

    $router = Container::get(Router::class);
    $dispatcher = Container::get(EventDispatcherInterface::class);
    $linkWhileLoading = null;
    $listener = function () use ($router, $dispatcher, &$listener, &$linkWhileLoading): void {
        $dispatcher->removeListener(DocumentEvents::POST_LOAD, $listener);
        $linkWhileLoading = $router->generate('news_detail', ['id' => 1]);
    };
    $dispatcher->addListener(DocumentEvents::POST_LOAD, $listener);

    $firstLink = $router->generate('news_detail', ['id' => 2]);
    $laterLink = $router->generate('news_detail', ['id' => 3]);

    expect($linkWhileLoading)->toBe('/news/1')
        ->and($firstLink)->toBe('/news/2')
        ->and($laterLink)->toBe('/news/3');
});

it('rejects a request to a static route with a PHP function as controller', function () {
    StaticRouteFactory::new()
        ->withPattern('@^/probe$@', '/probe')
        ->create(['name' => 'probe', 'controller' => 'phpinfo', 'variables' => '']);

    expect(answerTo('/probe')->getStatusCode())->toBe(400);
});
