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

use OpenDxp\Db;
use OpenDxp\Model\DataObject\Objectbrick\Data\TestDimensions;
use OpenDxp\Model\DataObject\TestLazyRelations;
use OpenDxp\Model\DataObject\TestProduct;
use OpenDxp\Test\Factory\TestProductFactory;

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

it('reads no localized brick table the query does not use', function () {
    $listing = new TestLazyRelations\Listing();
    $listing->addObjectbrick('TestLocalizedLazyBrick');
    $query = $listing->getQueryBuilder()->select('COUNT(*)');

    $tables = array_column(
        Db::get()->fetchAllAssociative('EXPLAIN ' . $query->getSQL(), $query->getParameters()),
        'table',
    );

    expect($tables)->toContain('TestLocalizedLazyBrick')->not->toContain('TestLocalizedLazyBrick_localized');
})->skip(
    fn () => !str_contains((string) Db::get()->fetchOne('SELECT VERSION()'), 'MariaDB'),
    'Only MariaDB leaves out the joins a query does not need.',
);
