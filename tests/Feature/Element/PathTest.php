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

use OpenDxp\Model\Element\Service;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\DataObjectFolderFactory;
use OpenDxp\Test\Factory\DocumentFolderFactory;

it('finds an element under its new path once it was moved', function (string $factory, string $folderFactory) {
    $element = $factory::createOne();
    $folder = $folderFactory::createOne();
    $key = sprintf('%s-moved', $element->getKey());
    $newPath = sprintf('%s/%s', $folder->getRealFullPath(), $key);
    $element->setParentId($folder->getId());
    $element->setKey($key);

    $element->save();

    expect($element::getByPath($newPath)?->getId())->toBe($element->getId());
})->with('elements with folders');

it('moves only the start of the path of a child whose path repeats the moved key', function (string $folderFactory) {
    $moved = $folderFactory::createOne();
    $target = $folderFactory::createOne();
    $between = $folderFactory::new()->withParent($moved)->create();
    $repeated = $folderFactory::new()->withParent($between)->create(['key' => $moved->getKey()]);
    $child = $folderFactory::new()->withParent($repeated)->create();
    $expectedPath = sprintf('%s/%s', $target->getRealFullPath(), substr($child->getRealFullPath(), 1));
    $moved->setParentId($target->getId());

    $moved->save();

    expect(Elements::refresh($child)->getRealFullPath())->toBe($expectedPath);
})->with([
    'an asset folder' => AssetFolderFactory::class,
    'a document folder' => DocumentFolderFactory::class,
    'an object folder' => DataObjectFolderFactory::class,
]);

it('knows the path of a saved element', function (string $element, string $factory) {
    $saved = $factory::createOne();

    $exists = Service::pathExists(
        $saved->getRealFullPath(),
        Service::getElementType($saved),
    );

    expect($exists)->toBeTrue();
})->with('elements');

it('knows a path that holds no element', function (string $type) {
    $exists = Service::pathExists('/nothing-is-saved-here', $type);

    expect($exists)->toBeFalse();
})->with([
    'an asset' => 'asset',
    'a document' => 'document',
    'an object' => 'object',
]);
