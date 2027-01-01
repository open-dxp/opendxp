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

use Exception;
use OpenDxp\Db;
use OpenDxp\Model\Document;
use OpenDxp\Model\Document\Snippet;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\DocumentFolderFactory;
use OpenDxp\Test\Factory\DocumentPageFactory;

it('refuses to be saved without a parent', function (string $factory, string $type, ?int $parentId) {
    $unsaved = $factory::new()
        ->unsaved()
        ->create();
    $unsaved->setParentId($parentId);

    expect(fn () => $unsaved->save())->toThrow(
        Exception::class,
        sprintf(
            'New %s "%s" cannot be saved. It has no parent. Set the parent ID to 1 to place it in the root folder.',
            $type,
            $unsaved->getKey(),
        ),
    );
})
    ->with('element types')
    ->with([
        'a parent id of zero' => [0],
        'no parent id' => [null],
    ]);

it('refuses to be its own parent', function (string $factory, string $type) {
    $saved = $factory::createOne();
    $saved->setParentId($saved->getId());

    expect(fn () => $saved->save())->toThrow(
        Exception::class,
        sprintf(
            '%s %s (ID %d) cannot be saved. It cannot be its own parent.',
            ucfirst($type),
            $saved->getRealFullPath(),
            $saved->getId(),
        ),
    );
})->with('element types');

it('refuses to be moved below its descendants', function (string $factory, string $type) {
    $element = $factory::createOne();
    $child = $factory::new()
        ->withParent($element)
        ->create();
    $grandchild = $factory::new()
        ->withParent($child)
        ->create();
    $path = $element->getRealFullPath();
    $moved = Elements::refresh($element);
    $moved->setParentId($grandchild->getId());

    expect(fn () => $moved->save())
        ->toThrow(
            Exception::class,
            sprintf(
                '%s %s (ID %d) cannot be saved. It cannot be moved below one of its descendants.',
                ucfirst($type),
                $path,
                $moved->getId(),
            ),
        )
        ->and(Elements::refresh($moved)->getRealFullPath())
        ->toBe($path);
})->with('elements to move');

it('moves below an element whose key starts the same', function (string $factory) {
    $moved = $factory::createOne(['key' => 'products']);
    $target = $factory::createOne(['key' => 'products-archive']);
    $moved->setParentId($target->getId());

    $moved->save();

    expect($moved->getRealFullPath())->toBe('/products-archive/products');
})->with('elements to move');

it('refuses a parent that another process deleted', function (string $factory, string $type) {
    $moved = $factory::createOne();
    $parent = $factory::createOne();
    Db::get()->delete(sprintf('%ss', $type), ['id' => $parent->getId()]);
    $moved->setParentId($parent->getId());

    expect(fn () => $moved->save())->toThrow(
        Exception::class,
        sprintf('Its parent %d does not exist.', $parent->getId()),
    );
})->with('elements to move');

it('refuses to move an asset folder into its own subfolder', function () {
    $folder = AssetFolderFactory::createOne();
    $subfolder = AssetFolderFactory::new()
        ->withParent($folder)
        ->create();
    $folder->setParentId($subfolder->getId());

    expect(fn () => $folder->save())->toThrow(
        Exception::class,
        sprintf(
            'Asset %s (ID %d) cannot be saved. It cannot be moved into its own subfolder.',
            $folder->getRealFullPath(),
            $folder->getId(),
        ),
    );
});

it('moves an asset folder into a folder whose name starts the same', function () {
    $folder = AssetFolderFactory::createOne(['filename' => 'products']);
    $target = AssetFolderFactory::createOne(['filename' => 'products-archive']);

    $folder->setParentId($target->getId())->save();

    expect($folder->getRealFullPath())->toBe('/products-archive/products');
});

it('refuses a parent that does not exist', function (string $factory, string $type) {
    $unsaved = $factory::new()
        ->unsaved()
        ->create();
    $unsaved->setParentId(999999);

    expect(fn () => $unsaved->save())->toThrow(
        Exception::class,
        sprintf(
            'New %s "%s" cannot be saved. Its parent 999999 does not exist.',
            $type,
            $unsaved->getKey(),
        ),
    );
})->with('element types');

it('keeps its parent when a version from before the move is published', function (
    string $factory,
    string $folderFactory,
) {
    $folder = $folderFactory::createOne();
    $element = $factory::createOne();
    $version = $element->saveVersion();
    $moved = Elements::refresh($element);
    $moved->setParentId($folder->getId())->save();

    $version->loadData()->save();

    expect(Elements::refresh($element))
        ->getParentId()
        ->toBe($folder->getId())
        ->getRealFullPath()
        ->toBe($moved->getRealFullPath());
})->with('elements with folders');

it('keeps its parent when a version from before a page became a snippet is published', function () {
    $folder = DocumentFolderFactory::createOne();
    $page = DocumentPageFactory::createOne();
    $version = $page->saveVersion();
    $snippet = new Snippet();
    $snippet
        ->setId($page->getId())
        ->setKey($page->getKey())
        ->setParentId($folder->getId())
        ->save();

    $version->loadData()->save();

    $published = Document::getById($page->getId(), ['force' => true]);
    expect($published->getParentId())->toBe($folder->getId());
});
