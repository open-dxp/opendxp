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

namespace OpenDxp\Tests\Feature\Schema;

use OpenDxp\Db;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\Data;
use OpenDxp\Model\DataObject\Fieldcollection;
use OpenDxp\Model\DataObject\Folder;
use OpenDxp\Model\DataObject\Objectbrick;
use OpenDxp\Model\DataObject\Service;
use OpenDxp\Tool;

function schemaField(string $type, string $name, bool $indexed = false): Data
{
    $field = new $type();
    $field->setName($name);
    $field->setIndex($indexed);
    if (method_exists($field, 'setUnique')) {
        $field->setUnique($indexed);
    }

    return $field;
}

/**
 * Saves the class with these fields, also as localized fields.
 *
 * @param list<Data> $fields
 */
function saveSchemaFields(ClassDefinition $class, array $fields): void
{
    $class->getFieldDefinition('localizedfields')->setChildren($fields);
    $layout = $class->getLayoutDefinitions();
    $layout->setChildren([$class->getFieldDefinition('localizedfields'), ...$fields]);
    $class->setLayoutDefinitions($layout);
    $class->save();
}

/**
 * @return array<string, string> types by column
 */
function schemaColumns(string $table): array
{
    $columns = Db::get()->fetchAllKeyValue(
        "SELECT column_name, data_type FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = ? AND column_name LIKE 'f\\_%'",
        [$table]
    );
    ksort($columns);

    return $columns;
}

/**
 * @return array<string, string> columns by index
 */
function schemaIndexes(string $table): array
{
    return Db::get()->fetchAllKeyValue(
        "SELECT index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = ? AND index_name LIKE '%\\_index\\_%' GROUP BY index_name ORDER BY index_name",
        [$table]
    );
}

afterEach(function () {
    Fieldcollection\Definition::getByKey('ChangeCollection')?->delete();
    Objectbrick\Definition::getByKey('ChangeBrick')?->delete();
    ClassDefinition::getById('TC')?->delete();
    Folder::getByPath('/table-change')?->delete();
});

it('changes each table with one statement per kind of change', function () {
    $class = createSchemaClass('TC', 'TableChange');
    saveSchemaFields($class, [
        schemaField(Data\Input::class, 'f_removed1', true),
        schemaField(Data\Input::class, 'f_removed2', true),
        schemaField(Data\Input::class, 'f_text1', true),
        schemaField(Data\Input::class, 'f_text2', true),
        schemaField(Data\Input::class, 'f_rename', true),
    ]);
    $id = Service::createFolderByPath('/table-change')->getId();
    foreach (['object_store_TC', 'object_query_TC'] as $table) {
        Db::get()->insert($table, ['oo_id' => $id, 'f_text1' => 'text', 'f_rename' => 'renamed']);
    }

    $statements = countStatements(fn () => saveSchemaFields($class, [
        schemaField(Data\Textarea::class, 'f_text1'),
        schemaField(Data\Textarea::class, 'f_text2'),
        schemaField(Data\Input::class, 'f_Rename', true),
        schemaField(Data\Input::class, 'f_new1', true),
        schemaField(Data\Input::class, 'f_new2', true),
        schemaField(Data\QuantityValue::class, 'f_new3'),
    ]), 'Com_alter_table');

    $columns = [
        'f_Rename' => 'varchar',
        'f_new1' => 'varchar',
        'f_new2' => 'varchar',
        'f_new3__unit' => 'varchar',
        'f_new3__value' => 'double',
        'f_text1' => 'longtext',
        'f_text2' => 'longtext',
    ];
    foreach (['object_store_TC', 'object_query_TC'] as $table) {
        expect(Db::get()->fetchNumeric("SELECT f_text1, f_Rename, f_new1 FROM $table"))->toBe(['text', 'renamed', null]);
    }
    foreach (['object_store_TC', 'object_query_TC', 'object_localized_data_TC', 'object_localized_query_TC_de'] as $table) {
        expect(schemaColumns($table))->toBe($columns, $table);
    }
    expect(schemaIndexes('object_store_TC'))
        ->toBe(['u_index_f_new1' => 'f_new1', 'u_index_f_new2' => 'f_new2', 'u_index_f_rename' => 'f_Rename'])
        ->and(schemaIndexes('object_query_TC'))
        ->toBe(['p_index_f_new1' => 'f_new1', 'p_index_f_new2' => 'f_new2', 'p_index_f_rename' => 'f_Rename'])
        ->and(schemaIndexes('object_localized_data_TC'))
        ->toBe(['u_index_f_new1' => 'f_new1,language', 'u_index_f_new2' => 'f_new2,language', 'u_index_f_rename' => 'f_Rename,language'])
        // 6 for each of the store, query and localized tables and 1 for the default class name
        ->and($statements)->toBe(6 * (3 + count(Tool::getValidLanguages())) + 1);
});

it('adds a column that only fits into the row after another column shrinks', function () {
    // a row holds up to 65535 bytes, a character takes up to 4
    $long = fn (string $name) => schemaField(Data\Input::class, $name)->setColumnLength(15000);
    $class = createSchemaClass('TC', 'TableChange');
    saveSchemaFields($class, [$long('f_old')]);

    saveSchemaFields($class, [schemaField(Data\Input::class, 'f_old'), $long('f_new')]);

    expect(schemaColumns('object_store_TC'))->toBe(['f_new' => 'varchar', 'f_old' => 'varchar']);
});

it('creates a deleted object brick again', function () {
    createSchemaClass('TC', 'TableChange', ['ChangeBrick']);
    $brick = createSchemaBrick('ChangeBrick', 'TableChange');
    $layout = $brick->getLayoutDefinitions();
    $layout->addChild(schemaField(Data\Input::class, 'f_input'));
    $brick->setLayoutDefinitions($layout);
    $brick->save();
    // a save without changes leaves the columns in the runtime cache
    $brick->save();
    $brick->delete();

    $brick->save();

    expect(schemaColumns('object_brick_store_ChangeBrick_TC'))->toBe(['f_input' => 'varchar']);
});

it('keeps the indexes of an object brick that does not change', function () {
    createSchemaClass('TC', 'TableChange', ['ChangeBrick']);
    $brick = createSchemaBrick('ChangeBrick', 'TableChange');
    $layout = $brick->getLayoutDefinitions();
    $layout->addChild(schemaField(Data\Input::class, 'f_Indexed', true));
    $brick->setLayoutDefinitions($layout);
    $brick->save();

    $statements = countStatements(fn () => $brick->save(), 'Com_alter_table');

    expect(schemaIndexes('object_brick_store_ChangeBrick_TC'))->toBe(['u_index_f_Indexed' => 'f_Indexed'])
        ->and(schemaIndexes('object_brick_query_ChangeBrick_TC'))->toBe(['p_index_f_Indexed' => 'f_Indexed'])
        ->and($statements)->toBe(0);
});

it('changes the table of a field collection', function () {
    $collection = new Fieldcollection\Definition();
    $collection->setKey('ChangeCollection');
    $collection->setLayoutDefinitions(localizedTextLayout());
    $collection->save();
    $class = createSchemaClass('TC', 'TableChange');
    $class->getFieldDefinition('collections')->setAllowedTypes(['ChangeCollection']);
    $class->save();

    $layout = $collection->getLayoutDefinitions();
    $layout->addChild(schemaField(Data\Input::class, 'f_unique', true));
    $collection->setLayoutDefinitions($layout);
    $collection->save();

    expect(schemaColumns('object_collection_ChangeCollection_TC'))->toBe(['f_unique' => 'varchar'])
        ->and(schemaIndexes('object_collection_ChangeCollection_TC'))->toBe(['u_index_f_unique' => 'f_unique,fieldname']);
});
