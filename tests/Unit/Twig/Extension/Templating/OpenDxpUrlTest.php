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

namespace OpenDxp\Tests\Unit\Twig\Extension\Templating;

use OpenDxp\Http\RequestHelper;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\LinkGeneratorInterface;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Twig\Extension\Templating\OpenDxpUrl;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

function urlHelperFor(string $uri): OpenDxpUrl
{
    $request = Request::create($uri);
    $request->attributes->set('_route', 'news');
    $requests = new RequestStack();
    $requests->push($request);
    $routes = new RouteCollection();
    $routes->add('news', new Route('/news'));
    $context = (new RequestContext())->fromRequest($request);

    return new OpenDxpUrl(new UrlGenerator($routes, $context), new RequestHelper($requests, $context));
}

it('keeps an object parameter from the query string as a plain parameter', function (string $query, string $expected) {
    $url = urlHelperFor('/news?' . $query);

    expect($url(['page' => 2]))->toBe($expected);
})->with([
    'a word' => [
        'object=foo',
        '/news?object=foo&page=2',
    ],
    'a class with getClass' => [
        'object=' . rawurlencode(Concrete::class),
        '/news?object=' . rawurlencode(Concrete::class) . '&page=2',
    ],
    'a class with getLinkGenerator' => [
        'object=' . rawurlencode(ClassDefinition::class),
        '/news?object=' . rawurlencode(ClassDefinition::class) . '&page=2',
    ],
    'a list' => [
        'object%5B%5D=x',
        '/news?object%5B0%5D=x&page=2',
    ],
]);

it('asks an object passed by the template for its link generator', function () {
    $linkGenerator = new class() implements LinkGeneratorInterface {
        public function generate(object $object, array $params = []): string
        {
            return '/generated/' . $object->getKey() . '?page=' . $params['parameters']['page'];
        }
    };
    $object = new class($linkGenerator) {
        public function __construct(private LinkGeneratorInterface $linkGenerator)
        {
        }

        public function getLinkGenerator(): LinkGeneratorInterface
        {
            return $this->linkGenerator;
        }

        public function getKey(): string
        {
            return 'news-item';
        }
    };
    $url = urlHelperFor('/news?object=foo');

    expect($url(['object' => $object, 'page' => 2]))->toBe('/generated/news-item?page=2');
});

it('keeps the other query parameters', function () {
    $url = urlHelperFor('/news?sort=asc');

    expect($url(['page' => 2]))->toBe('/news?sort=asc&page=2');
});
