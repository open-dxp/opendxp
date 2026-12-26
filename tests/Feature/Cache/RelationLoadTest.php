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

namespace OpenDxp\Tests\Feature\Cache;

use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db;
use OpenDxp\Model\DataObject\TestFieldTypes;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\DocumentFolderFactory;
use OpenDxp\Test\Factory\TestCategoryFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

beforeEach(fn () => useApplicationCache());

/**
 * Loads the relations of an object whose related elements an earlier request cached.
 *
 * @return array{list<ElementInterface>, int} the related elements and the number of selects
 */
function loadRelation(string $field, array $related, array $uncached = []): array
{
    $object = TestFieldTypesFactory::createOne([$field => $related]);
    foreach ($related as $element) {
        if (!in_array($element, $uncached, true)) {
            cacheAsAnEarlierRequest($element);
        }
    }
    RuntimeCache::clear();
    $object = TestFieldTypes::getById($object->getId(), ['force' => true]);

    $loaded = [];
    $selects = countStatements(function () use ($object, $field, &$loaded) {
        $loaded = $object->get($field);
    }, 'Com_select');

    return [$loaded, $selects];
}

dataset('relations', [
    'objects' => ['lazyObjects', fn (int $count) => TestCategoryFactory::createMany($count)],
    'elements of every type' => ['lazyMultihref', fn (int $count) => [
        ...TestCategoryFactory::createMany($count),
        ...AssetFolderFactory::createMany($count),
        ...DocumentFolderFactory::createMany($count),
    ]],
]);

it('reads the cached elements of a relation at once', function (string $field, callable $create) {
    [, $selectsForFew] = loadRelation($field, $create(1));
    [$loaded, $selectsForMany] = loadRelation($field, $many = $create(5));

    expect(elementIds($loaded))->toBe(elementIds($many))
        ->and($selectsForMany)->toBe($selectsForFew);
})->with('relations');

it('keeps the order of a relation when only some of its elements are cached', function (string $field, callable $create) {
    $related = array_reverse($create(3));
    [$loaded] = loadRelation($field, $related, [$related[1]]);

    expect(elementIds($loaded))->toBe(elementIds($related));
})->with('relations');

it('leaves out a related element that no longer exists', function () {
    $related = TestCategoryFactory::createMany(3);
    $object = TestFieldTypesFactory::createOne(['lazyObjects' => $related]);
    array_map(cacheAsAnEarlierRequest(...), [$related[0], $related[2]]);
    Db::get()->delete('objects', ['id' => $related[1]->getId()]);
    RuntimeCache::clear();

    $loaded = TestFieldTypes::getById($object->getId(), ['force' => true])->getLazyObjects();

    expect(elementIds($loaded))->toBe(elementIds([$related[0], $related[2]]));
});
