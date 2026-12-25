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

namespace OpenDxp\Tests\Feature\DataObject;

use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\Objectbrick\Data\TestDimensions;
use OpenDxp\Model\DataObject\TestLazyRelations;
use OpenDxp\Model\DataObject\TestProduct;
use OpenDxp\Test\Factory\TestProductFactory;

/**
 * @return string[] the tables the database reads for the total count
 */
function tablesOfTotalCount(TestLazyRelations\Listing|TestProduct\Listing $listing): array
{
    $query = $listing->getQueryBuilder()->select('COUNT(*)');

    return array_column(
        Db::get()->fetchAllAssociative('EXPLAIN ' . $query->getSQL(), $query->getParameters()),
        'table',
    );
}

it('finds the objects by a value of a brick', function () {
    $wide = TestProductFactory::new()
        ->withObjectbrick('attributes', TestDimensions::class, ['width' => 'wide'])
        ->create();
    TestProductFactory::new()
        ->withObjectbrick('attributes', TestDimensions::class, ['width' => 'narrow'])
        ->create();
    TestProductFactory::createOne();
    $all = new TestProduct\Listing();
    $all->addObjectbrick('TestDimensions');
    $filtered = new TestProduct\Listing();
    $filtered->addObjectbrick('TestDimensions');
    $filtered->setCondition('TestDimensions.width = ?', ['wide']);

    expect($all)->getTotalCount()->toBe(3)
        ->and($filtered)->getTotalCount()->toBe(1)
        ->and($filtered->load()[0]->getId())->toBe($wide->getId());
});

it('reads no brick table the query does not use', function (string $class, string $brick) {
    $listing = new $class();
    $listing->addObjectbrick($brick);

    expect(array_intersect([$brick, $brick . '_localized'], tablesOfTotalCount($listing)))->toBe([]);
})->with([
    'brick' => [TestProduct\Listing::class, 'TestDimensions'],
    'localized brick' => [TestLazyRelations\Listing::class, 'TestLocalizedLazyBrick'],
])->skip(
    fn () => !str_contains((string) Db::get()->fetchOne('SELECT VERSION()'), 'MariaDB'),
    'Only MariaDB leaves out the joins a query does not need.',
);

it('joins a brick for every field when several allow it', function () {
    $class = ClassDefinition::getByName('TestProduct');
    $second = clone $class->getFieldDefinition('attributes');
    $second->setName('moreAttributes');
    $class->addFieldDefinition('moreAttributes', $second);
    RuntimeCache::set('class_' . $class->getId(), $class);
    $listing = new TestProduct\Listing();
    $listing->addObjectbrick('TestDimensions');

    try {
        $sql = $listing->getQueryBuilder()->getSQL();
    } finally {
        RuntimeCache::clear();
    }

    expect($sql)->toContain('object_brick_query_TestDimensions')->not->toContain('fieldname');
});
