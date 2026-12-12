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
use OpenDxp\Twig\Extension\Templating\OpenDxpUrl;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

function opendxpUrlOn(string $uri): OpenDxpUrl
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

it('keeps an object from the query string as a parameter of the link', function (string $query, string $expected) {
    $url = opendxpUrlOn('/news?' . $query);

    $link = $url(['page' => 2]);

    expect($link)->toBe($expected);
})->with([
    'a class name' => [
        'object=OpenDxp%5CModel%5CDataObject%5CConcrete',
        '/news?object=OpenDxp%5CModel%5CDataObject%5CConcrete&page=2',
    ],
    'the name of a class with a link generator' => [
        'object=OpenDxp%5CModel%5CDataObject%5CClassDefinition',
        '/news?object=OpenDxp%5CModel%5CDataObject%5CClassDefinition&page=2',
    ],
    'a list' => [
        'object%5B%5D=x',
        '/news?object%5B0%5D=x&page=2',
    ],
]);
