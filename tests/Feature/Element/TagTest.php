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

use InvalidArgumentException;
use OpenDxp\Db;
use OpenDxp\Model\Element\Tag;
use OpenDxp\Test\Factory\TagFactory;

it('updates the paths of all descendants when a tag moves', function (Tag $moved, int $parentId, string $path) {
    $child = TagFactory::new()->withParent($moved)->create();
    $grandchild = TagFactory::new()->withParent($child)->create();

    $moved->setParentId($parentId)->save();

    $paths = Db::get()->fetchFirstColumn(
        'SELECT idPath FROM tags WHERE id IN (?, ?) ORDER BY id',
        [
            $child->getId(),
            $grandchild->getId(),
        ],
    );

    expect($paths)->toBe([
        sprintf('%s%d/', $path, $moved->getId()),
        sprintf('%s%d/%d/', $path, $moved->getId(), $child->getId()),
    ]);
})->with([
    'from the top level' => function () {
        $target = TagFactory::createOne();

        return [TagFactory::createOne(), $target->getId(), $target->getFullIdPath()];
    },
    'to the top level' => function () {
        $parent = TagFactory::createOne();

        return [TagFactory::new()->withParent($parent)->create(), 0, '/'];
    },
    'between two parents' => function () {
        $parent = TagFactory::createOne();
        $target = TagFactory::new()->withParent(TagFactory::createOne())->create();

        return [TagFactory::new()->withParent($parent)->create(), $target->getId(), $target->getFullIdPath()];
    },
]);

it('refuses the tag itself and its descendants as parent', function (Tag $tag, Tag $parent) {
    expect(fn () => $tag->setParentId($parent->getId()))
        ->toThrow(InvalidArgumentException::class)
        ->and($tag->getParentId())
        ->toBe(0);
})->with([
    'the tag itself' => function () {
        $tag = TagFactory::createOne();

        return [$tag, $tag];
    },
    'a grandchild' => function () {
        $tag = TagFactory::createOne();
        $child = TagFactory::new()->withParent($tag)->create();

        return [$tag, TagFactory::new()->withParent($child)->create()];
    },
]);
