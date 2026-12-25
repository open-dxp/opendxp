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
 * @copyright  Copyright (c) Pimcore GmbH (https://pimcore.com)
 * @copyright  Modification Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Tests\Feature\Element;

use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Model\Element\Service;
use OpenDxp\Test\Factory\AbstractElementFactory;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\DocumentFolderFactory;
use OpenDxp\Test\Factory\TestCategoryFactory;

/**
 * @return array{grandparent: ElementInterface, parent: ElementInterface, child: ElementInterface, sibling: ElementInterface}
 */
function createTree(AbstractElementFactory $factory): array
{
    $grandparent = $factory->create();
    $parent = $factory->withParent($grandparent)->create();

    return [
        'grandparent' => $grandparent,
        'parent' => $parent,
        'child' => $factory->withParent($parent)->create(),
        'sibling' => $factory->withParent($grandparent)->create(),
    ];
}

/**
 * @param array<string, ElementInterface> $tree
 *
 * @return list<string> the names of the locked elements
 */
function lockedIn(array $tree): array
{
    return array_keys(array_filter($tree, static fn (ElementInterface $element): bool => Service::getElementById(
        Service::getElementType($element),
        $element->getId(),
    )->isLocked()));
}

function lock(ElementInterface $element, string $lock): void
{
    $element->setLocked($lock);
    $element->save();
}

dataset('element types', [
    'assets' => [fn () => AssetFolderFactory::new()],
    'documents' => [fn () => DocumentFolderFactory::new()],
    'data objects' => [fn () => TestCategoryFactory::new()],
]);

afterEach(function () {
    RuntimeCache::enable();
});

it('locks an element, everything above it and what it propagates to', function (AbstractElementFactory $factory, string $name, string $lock, array $expected) {
    $tree = createTree($factory);
    lock($tree[$name], $lock);
    $withRuntimeCache = lockedIn($tree);
    RuntimeCache::clear();
    RuntimeCache::disable();

    expect($withRuntimeCache)->toBe($expected)
        ->and(lockedIn($tree))->toBe($expected);
})->with('element types')->with([
    'child' => ['child', 'self', ['grandparent', 'parent', 'child']],
    'parent' => ['parent', 'self', ['grandparent', 'parent']],
    'parent with children' => ['parent', 'propagate', ['grandparent', 'parent', 'child']],
    'grandparent with children' => ['grandparent', 'propagate', ['grandparent', 'parent', 'child', 'sibling']],
]);

it('sees a lock that changes after the first check', function (AbstractElementFactory $factory) {
    $tree = createTree($factory);
    $before = lockedIn($tree);
    lock($tree['child'], 'self');
    $locked = lockedIn($tree);
    $tree['grandparent']->unlockPropagate();
    unset($tree['child']); // it is still in memory with its own lock

    expect($before)->toBe([])
        ->and($locked)->toBe(['grandparent', 'parent', 'child'])
        ->and(lockedIn($tree))->toBe([]);
})->with('element types');

it('sees that a locked element was moved away or deleted', function (AbstractElementFactory $factory) {
    $tree = createTree($factory);
    lock($tree['child'], 'self');
    lockedIn($tree);
    $tree['parent']->setParent($tree['sibling']);
    $tree['parent']->save();
    $moved = lockedIn($tree);
    $tree['child']->delete();
    unset($tree['child']);

    expect($moved)->toBe(['grandparent', 'parent', 'child', 'sibling'])
        ->and(lockedIn($tree))->toBe([]);
})->with('element types');

it('reads the locks once for many elements', function (AbstractElementFactory $factory) {
    $tree = createTree($factory);
    lockedIn($tree);

    expect(countStatements(static fn () => lockedIn($tree), 'Com_select'))->toBe(0);
})->with('element types');

it('sees a lock another process sets', function (AbstractElementFactory $factory) {
    $tree = createTree($factory);
    lockedIn($tree);
    $type = Service::getElementType($tree['parent']);
    Db::get()->insert('tree_locks', ['id' => $tree['parent']->getId(), 'type' => $type, 'locked' => 'propagate']);
    usleep(1_100_000);

    // the locked parent is still in memory without its lock
    expect(lockedIn($tree))->toBe(['grandparent', 'child']);
})->with('element types');

it('forgets a lock that is rolled back', function () {
    $tree = createTree(TestCategoryFactory::new());
    Db::get()->beginTransaction();
    Db::get()->insert('tree_locks', ['id' => $tree['child']->getId(), 'type' => 'object', 'locked' => 'self']);
    $inTransaction = lockedIn($tree);
    Db::get()->rollBack();

    expect($inTransaction)->toBe(['grandparent', 'parent'])
        ->and(lockedIn($tree))->toBe([]);
});

it('still finds a lock when there are too many to keep', function () {
    $tree = createTree(TestCategoryFactory::new());
    lock($tree['child'], 'self');
    foreach (range(1, 500) as $index) {
        Db::get()->insert('objects', ['parentId' => $tree['sibling']->getId(), 'type' => 'folder', '`key`' => 'k' . $index, 'path' => $tree['sibling']->getRealFullPath() . '/']);
        Db::get()->insert('tree_locks', ['id' => (int) Db::get()->lastInsertId(), 'type' => 'object', 'locked' => 'self']);
    }
    RuntimeCache::clear();

    expect(lockedIn($tree))->toBe(['grandparent', 'parent', 'child', 'sibling']);
});
