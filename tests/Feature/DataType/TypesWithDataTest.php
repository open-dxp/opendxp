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

namespace OpenDxp\Tests\Feature\DataType;

use OpenDxp\Db;
use OpenDxp\Model\DataObject\Objectbrick;
use OpenDxp\Test\Factory\TestProductFactory;

/**
 * @param array<string, string> $tables type => table
 *
 * @return array<string, string>
 */
function tablesWithData(object $dao, object $object, array $tables): array
{
    return (fn () => $this->getTablesWithData($object, $tables))->call($dao);
}

it('loads only the types an object uses', function () {
    $object = TestProductFactory::new()
        ->withObjectbrick('attributes', Objectbrick\Data\TestDimensions::class, ['width' => 'wide'])
        ->create();
    $dao = $object->getAttributes()->getDao();
    $table = 'object_brick_store_TestDimensions_' . $object->getClassId();
    Db::get()->executeStatement('CREATE TEMPORARY TABLE empty_brick_1 AS SELECT * FROM ' . $table . ' LIMIT 0');
    Db::get()->executeStatement('CREATE TEMPORARY TABLE empty_brick_2 AS SELECT * FROM ' . $table . ' LIMIT 0');
    $tables = ['First' => 'empty_brick_1', 'TestDimensions' => $table, 'Last' => 'empty_brick_2'];

    expect(tablesWithData($dao, $object, $tables))->toBe(['TestDimensions' => $table]);
});

it('asks every table when one of them does not exist', function () {
    $object = TestProductFactory::new()
        ->withObjectbrick('attributes', Objectbrick\Data\TestDimensions::class, ['width' => 'wide'])
        ->create();
    $table = 'object_brick_store_TestDimensions_' . $object->getClassId();
    $tables = ['TestDimensions' => $table, 'Second' => 'missing_table', 'Last' => $table];

    expect(tablesWithData($object->getAttributes()->getDao(), $object, $tables))->toBe($tables);
});
