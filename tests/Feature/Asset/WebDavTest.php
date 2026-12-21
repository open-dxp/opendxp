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

namespace OpenDxp\Tests\Feature\Asset;

use OpenDxp\Model\Asset;
use OpenDxp\Model\Asset\WebDAV\Service;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\AssetTextFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\TestFoundation\Admin;
use OpenDxp\TestFoundation\Browser;
use Sabre\DAV\Exception;
use Sabre\HTTP\Request;
use Sabre\HTTP\Response;

const LOCK_BODY = <<<'XML'
    <?xml version="1.0"?>
    <d:lockinfo xmlns:d="DAV:">
        <d:lockscope><d:exclusive/></d:lockscope>
        <d:locktype><d:write/></d:locktype>
    </d:lockinfo>
    XML;

/**
 * Returns the status code that the WebDAV server answers, the same way Sabre's Server::exec() does.
 */
function sendToWebDav(string $method, string $path, array $headers = [], string $body = ''): int
{
    $request = new Request($method, '/asset/webdav' . $path, $headers, $body);
    $request->setBaseUrl('/asset/webdav/');
    $response = new Response();

    try {
        Service::createServer('/asset/webdav/')->invokeMethod($request, $response, false);
    } catch (Exception $exception) {
        return $exception->getHTTPCode();
    }

    return $response->getStatus();
}

function createFileInFolder(): Asset
{
    return AssetTextFactory::createOne([
        'parentId' => AssetFolderFactory::createOne()->getId(),
    ]);
}

it('refuses an inactive user', function () {
    $user = UserFactory::new()
        ->withPassword('secret')
        ->create(['active' => false]);
    $server = [
        'PHP_AUTH_USER' => $user->getName(),
        'PHP_AUTH_PW' => 'secret',
    ];

    $response = Browser::start()
        ->get('/asset/webdav/', ['server' => $server])
        ->client()
        ->getResponse();

    expect($response->getStatusCode())->toBe(401);
});

it('finds no asset by its path without list permission', function () {
    $file = createFileInFolder();
    Admin::actingAs(
        UserFactory::new()
            ->withPermissions('assets')
            ->withAssetWorkspace($file->getParent(), 'list', 'view')
            ->withAssetWorkspace($file)
            ->create(),
    );

    expect(sendToWebDav('PROPFIND', $file->getRealFullPath(), ['Depth' => '0']))->toBe(404);
});

it('locks a file only with publish permission', function (array $permissions, int $status) {
    $file = createFileInFolder();
    Admin::actingAs(
        UserFactory::new()
            ->withPermissions('assets')
            ->withAssetWorkspace($file->getParent(), ...$permissions)
            ->create(),
    );

    expect(sendToWebDav('LOCK', $file->getRealFullPath(), [], LOCK_BODY))->toBe($status);
})->with([
    'with publish permission' => [['list', 'view', 'publish'], 200],
    'without publish permission' => [['list', 'view'], 403],
]);

it('moves a file into another folder only with the permissions of the asset tree', function (
    array $sourcePermissions,
    array $targetPermissions,
    int $status,
) {
    $file = createFileInFolder();
    $target = AssetFolderFactory::createOne();
    Admin::actingAs(
        UserFactory::new()
            ->withPermissions('assets')
            ->withAssetWorkspace($file->getParent(), 'list', 'view', ...$sourcePermissions)
            ->withAssetWorkspace($target, 'list', 'view', ...$targetPermissions)
            ->create(),
    );
    $destination = '/asset/webdav' . $target->getRealFullPath() . '/' . $file->getFilename();

    expect(sendToWebDav('MOVE', $file->getRealFullPath(), ['Destination' => $destination]))->toBe($status);
})->with([
    'with settings and create permission' => [['settings'], ['create'], 201],
    'without settings permission on the asset' => [[], ['create'], 403],
    'without create permission on the target folder' => [['settings'], [], 403],
]);
