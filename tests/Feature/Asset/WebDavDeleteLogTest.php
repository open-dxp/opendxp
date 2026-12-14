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
use OpenDxp\Model\Asset\WebDAV\File;
use OpenDxp\Model\Asset\WebDAV\Folder;
use OpenDxp\Model\Asset\WebDAV\Service;
use OpenDxp\Model\Asset\WebDAV\Tree;
use OpenDxp\Test\Factory\AssetTextFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\Test\Serialization\UntrustedObject;
use OpenDxp\TestFoundation\Admin;
use Symfony\Component\Filesystem\Filesystem;

afterEach(function () {
    UntrustedObject::clear();
    (new Filesystem())->remove(Service::getDeleteLogFile());
});

it('restores a deleted asset when another file moves to its path', function () {
    $deleted = AssetTextFactory::createOne(['filename' => 'report.txt']);
    AssetTextFactory::createOne(['filename' => 'report-new.txt']);
    $user = UserFactory::new()
        ->admin()
        ->create();
    $tree = new Tree(new Folder(Asset::getById(1)));

    Admin::actingAs($user);

    (new File($deleted))->delete();

    $tree->move('report-new.txt', 'report.txt');

    expect(Asset::getByPath('/report.txt'))
        ->getId()
        ->toBe($deleted->getId());
});

it('unserializes no disallowed class from a log entry with a wrong signature', function (string $signature) {
    $restored = Service::restoreDeletedAsset(serialize(new UntrustedObject()), $signature);

    expect($restored)
        ->toBeNull()
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
})->with([
    'no signature' => [''],
    'the signature of other data' => [fn () => Service::getDeleteLogSignature('other data')],
]);
