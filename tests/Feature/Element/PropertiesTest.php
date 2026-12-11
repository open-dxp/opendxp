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

namespace OpenDxp\Tests\Feature\Element;

use OpenDxp\Db;
use OpenDxp\Model\Asset;
use OpenDxp\Model\Element\Service;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\DocumentFolderFactory;
use OpenDxp\Test\Factory\TestProductFactory;

dataset('property holders', [
    'an asset folder' => AssetFolderFactory::class,
    'a document folder' => DocumentFolderFactory::class,
    'an object' => TestProductFactory::class,
]);

it('stores every property it is given', function (string $factory) {
    $holder = $factory::new()
        ->withProperty('first', 'input', 'one')
        ->withProperty('second', 'input', 'two')
        ->create();

    expect(Elements::refresh($holder))
        ->getProperty('first')
        ->toBe('one')
        ->getProperty('second')
        ->toBe('two');
})->with('property holders');

it('replaces a property that is set again', function (string $factory) {
    $holder = $factory::new()
        ->withProperty('first', 'input', 'one')
        ->create();
    $holder->setProperty('first', 'input', 'two');

    $holder->save();

    expect(Elements::refresh($holder)->getProperty('first'))->toBe('two');
})->with('property holders');

it('empties a property that is set to null and keeps the others', function (string $factory) {
    $holder = $factory::new()
        ->withProperty('first', 'input', 'one')
        ->withProperty('second', 'input', 'two')
        ->create();
    $holder->setProperty('first', 'input', null);

    $holder->save();

    expect(Elements::refresh($holder))
        ->getProperty('first')
        ->toBeNull()
        ->getProperty('second')
        ->toBe('two');
})->with('property holders');

it('passes an inheritable property down to a child', function (string $factory) {
    $parent = $factory::new()
        ->withInheritableProperty('inherited', 'input', 'one')
        ->create();

    $child = $factory::new()
        ->withParent($parent)
        ->create();

    expect(Elements::refresh($child)->getProperty('inherited'))->toBe('one');
})->with('property holders');

it('returns an element property as the element it points at', function (string $factory) {
    $image = AssetImageFactory::createOne();

    $holder = $factory::new()
        ->withProperty('image', 'asset', $image)
        ->create();

    expect(Elements::refresh($holder)->getProperty('image'))
        ->toBeInstanceOf(Asset::class)
        ->getId()
        ->toBe($image->getId());
})->with('property holders');

it('keeps its own property over an inherited one of the same name after it moves', function (string $factory) {
    $oldParent = $factory::createOne(['key' => 'a-old']);
    $newParent = $factory::new()
        ->withInheritableProperty('shared', 'input', 'inherited')
        ->create(['key' => 'z-new']);
    $holder = $factory::new()
        ->withParent($oldParent)
        ->withProperty('shared', 'input', 'own')
        ->create();
    $holder = Elements::refresh($holder);
    $holder->setParentId($newParent->getId());

    $holder->save();

    expect(Elements::refresh($holder)->getProperty('shared'))->toBe('own');
})->with('property holders');

it('leaves the properties of another element type alone when a folder of the same path moves', function () {
    $documentFolder = DocumentFolderFactory::createOne(['key' => 'shared-path']);
    $assetFolder = AssetFolderFactory::createOne(['key' => 'shared-path']);
    $asset = AssetFolderFactory::new()
        ->withParent($assetFolder)
        ->withProperty('kept', 'input', 'one')
        ->create();
    $documentFolder->setKey('moved-path');

    $documentFolder->save();

    expect(Db::get()->fetchOne('SELECT cpath FROM properties WHERE cid = ? AND ctype = "asset"', [$asset->getId()]))
        ->toBe($asset->getRealFullPath());
});

it('leaves the property paths below a sibling whose key differs only in case when an element moves', function (
    string $factory,
) {
    $moved = $factory::createOne();
    $factory::new()->withParent($moved)->create();
    $sibling = $factory::createOne(['key' => strtoupper($moved->getKey())]);
    $target = $factory::createOne();
    $child = $factory::new()
        ->withParent($sibling)
        ->withProperty('kept', 'input', 'one')
        ->create();
    $moved->setParentId($target->getId());

    $moved->save();

    expect(Db::get()->fetchOne(
        'SELECT cpath FROM properties WHERE cid = ? AND ctype = ?',
        [$child->getId(), Service::getElementType($child)],
    ))->toBe($child->getRealFullPath());
})->with('property holders');
