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

use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\CustomLayout;
use OpenDxp\Model\DataObject\ClassDefinition\Data;
use OpenDxp\Model\DataObject\ClassDefinition\Layout\Panel;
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
 * Returns a layout with this field, also as a localized field.
 */
function schemaLayout(string $field): Panel
{
    $localizedFields = new Data\Localizedfields();
    $localizedFields->setName('localizedfields');
    $localizedFields->addChild(schemaField(Data\Input::class, $field));
    $layout = new Panel();
    $layout->setName('layout');
    $layout->setChildren([
        $localizedFields,
        schemaField(Data\Input::class, $field),
    ]);

    return $layout;
}

/**
 * Returns a composite index with these columns for each type of table.
 *
 * @param list<string> $columns
 *
 * @return list<array{index_key: string, index_type: string, index_columns: list<string>}>
 */
function schemaCompositeIndexes(array $columns): array
{
    return array_map(
        fn (string $type) => [
            'index_key' => 'index_both',
            'index_type' => $type,
            'index_columns' => $columns,
        ],
        ['store', 'query', 'localized_store', 'localized_query'],
    );
}

function createSchemaCustomLayout(
    string $description,
    string $id = 'TCLayout',
    string $name = 'TableChangeLayout',
): void {
    $layout = CustomLayout::create([
        'id' => $id,
        'name' => $name,
        'classId' => 'TC',
        'description' => $description,
    ]);
    $layout->setLayoutDefinitions(schemaLayout('f_input'));
    $layout->save();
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

it('creates a deleted class again with another field', function () {
    $create = function (string $field): ClassDefinition {
        $class = createSchemaClass('TC', 'TableChange');
        saveSchemaFields($class, [schemaField(Data\Input::class, $field)]);
        // a save without changes leaves the columns in the runtime cache
        $class->save();

        return $class;
    };
    $create('f_old')->delete();

    $create('f_new');

    expect(ClassDefinition::getById('TC')->getFieldDefinition('f_new')?->getName())->toBe('f_new');
    $tables = [
        'object_store_TC',
        'object_query_TC',
        'object_localized_data_TC',
        'object_localized_query_TC_de',
    ];
    foreach ($tables as $table) {
        expect(schemaColumns($table))->toBe(['f_new' => 'varchar'], $table);
    }
});

it('finds no deleted definition', function () {
    $collection = new Fieldcollection\Definition();
    $collection->setKey('ChangeCollection');
    $collection->setLayoutDefinitions(schemaLayout('f_input'));
    $collection->save();
    $class = createSchemaClass('TC', 'TableChange', ['ChangeBrick']);
    $brick = createSchemaBrick('ChangeBrick', 'TableChange');
    ClassDefinition::getById('TC');
    Fieldcollection\Definition::getByKey('ChangeCollection');

    $collection->delete();
    $brick->delete();
    $class->delete();

    expect([
        'collection' => Fieldcollection\Definition::getByKey('ChangeCollection')?->getKey(),
        'brick' => Objectbrick\Definition::getByKey('ChangeBrick')?->getKey(),
        'class' => ClassDefinition::getById('TC')?->getName(),
    ])->toBe([
        'collection' => null,
        'brick' => null,
        'class' => null,
    ]);
});

it('finds a class with the fields it was saved with last', function () {
    $class = createSchemaClass('TC', 'TableChange');
    ClassDefinition::getById('TC');

    saveSchemaFields($class, [schemaField(Data\Input::class, 'f_new')]);

    expect(ClassDefinition::getById('TC')->getFieldDefinition('f_new')?->getName())->toBe('f_new');
});

it('finds no deleted custom layout', function () {
    createSchemaClass('TC', 'TableChange');
    createSchemaCustomLayout('layout');
    CustomLayout::getByName('TableChangeLayout');

    CustomLayout::getById('TCLayout')->delete();

    expect([
        'by id' => CustomLayout::getById('TCLayout')?->getName(),
        'by name' => CustomLayout::getByName('TableChangeLayout')?->getName(),
    ])->toBe([
        'by id' => null,
        'by name' => null,
    ]);
});

it('finds a custom layout with the description it was saved with last', function () {
    createSchemaClass('TC', 'TableChange');
    createSchemaCustomLayout('old');
    CustomLayout::getById('TCLayout');
    CustomLayout::getByName('TableChangeLayout');

    createSchemaCustomLayout('new');

    expect(CustomLayout::getById('TCLayout')->getDescription())->toBe('new')
        ->and(CustomLayout::getByName('TableChangeLayout')->getDescription())->toBe('new');
});

it('finds a renamed custom layout only by its new name', function () {
    createSchemaClass('TC', 'TableChange');
    createSchemaCustomLayout('layout');

    CustomLayout::getByName('TableChangeLayout')
        ->setName('RenamedLayout')
        ->save();

    expect(CustomLayout::getByName('TableChangeLayout'))
        ->toBeNull()
        ->and(CustomLayout::getByName('RenamedLayout')->getId())
        ->toBe('TCLayout');
});

it('finds a custom layout by its ID when another custom layout has this ID as its name', function () {
    createSchemaClass('TC', 'TableChange');
    createSchemaCustomLayout('layout', id: 'TCLayout');
    createSchemaCustomLayout('other', id: 'TCOther', name: 'TCLayout');

    $byName = CustomLayout::getByName('TCLayout');

    expect($byName->getId())
        ->toBe('TCOther')
        ->and(CustomLayout::getById('TCLayout')->getName())
        ->toBe('TableChangeLayout');
});

it('keeps a custom layout that was created again when its class is saved', function () {
    $class = createSchemaClass('TC', 'TableChange');
    createSchemaCustomLayout('old');
    CustomLayout::getById('TCLayout')->delete();
    createSchemaCustomLayout('new');

    $class->save();

    RuntimeCache::clear();
    expect(CustomLayout::getById('TCLayout')->getDescription())->toBe('new');
});

it('creates a deleted object brick again with another field', function () {
    createSchemaClass('TC', 'TableChange', ['ChangeBrick']);
    $create = function (string $field): Objectbrick\Definition {
        $brick = createSchemaBrick('ChangeBrick', 'TableChange');
        $brick->setLayoutDefinitions(schemaLayout($field));
        $brick->save();
        // a save without changes leaves the columns in the runtime cache
        $brick->save();

        return $brick;
    };
    $create('f_old')->delete();

    $create('f_new');

    $tables = [
        'object_brick_store_ChangeBrick_TC',
        'object_brick_query_ChangeBrick_TC',
        'object_brick_localized_ChangeBrick_TC',
        'object_brick_localized_query_ChangeBrick_TC_de',
    ];
    foreach ($tables as $table) {
        expect(schemaColumns($table))->toBe(['f_new' => 'varchar'], $table);
    }
});

it('creates a deleted field collection again with another field', function () {
    $create = function (string $field): Fieldcollection\Definition {
        $collection = new Fieldcollection\Definition();
        $collection->setKey('ChangeCollection');
        $collection->setLayoutDefinitions(schemaLayout($field));
        $collection->save();

        return $collection;
    };
    $collection = $create('f_old');
    $class = createSchemaClass('TC', 'TableChange');
    $class->getFieldDefinition('collections')->setAllowedTypes(['ChangeCollection']);
    $class->save();
    // a save without changes leaves the columns in the runtime cache
    $collection->save();
    $collection->delete();

    $create('f_new');

    foreach (['object_collection_ChangeCollection_TC', 'object_collection_ChangeCollection_localized_TC'] as $table) {
        expect(schemaColumns($table))->toBe(['f_new' => 'varchar'], $table);
    }
});

it('loads a class that is saved twice after one of its field collections was deleted', function () {
    $collection = new Fieldcollection\Definition();
    $collection->setKey('ChangeCollection');
    $collection->setLayoutDefinitions(schemaLayout('f_input'));
    $collection->save();
    $class = createSchemaClass('TC', 'TableChange');
    $class->getFieldDefinition('collections')->setAllowedTypes(['ChangeCollection', 'TestFeature']);
    $class->save();
    $collection->delete();

    $class->save();
    $class->save();

    expect(ClassDefinition::getById('TC', true)->getFieldDefinition('collections')->getAllowedTypes())
        ->toBe(['TestFeature']);
});

it('updates the localized table of a field collection that a new definition replaces', function () {
    $replace = function (string $field): void {
        $collection = new Fieldcollection\Definition();
        $collection->setKey('ChangeCollection');
        $collection->setLayoutDefinitions(schemaLayout($field));
        $collection->save();
    };
    $replace('f_old');
    $class = createSchemaClass('TC', 'TableChange');
    $class->getFieldDefinition('collections')->setAllowedTypes(['ChangeCollection']);
    $class->save();

    $replace('f_new');

    expect(schemaColumns('object_collection_ChangeCollection_localized_TC'))->toBe(['f_new' => 'varchar']);
});

it('drops a composite index before its field becomes a text field', function (array $columns, array $indexes) {
    $class = createSchemaClass('TC', 'TableChange');
    $class->setCompositeIndices(schemaCompositeIndexes(['f_a', 'f_b', 'f_text']));
    saveSchemaFields($class, [
        schemaField(Data\Input::class, 'f_a'),
        schemaField(Data\Input::class, 'f_b'),
        schemaField(Data\Input::class, 'f_text'),
    ]);

    $class->setCompositeIndices(schemaCompositeIndexes($columns));
    saveSchemaFields($class, [
        schemaField(Data\Input::class, 'f_a'),
        schemaField(Data\Input::class, 'f_b'),
        schemaField(Data\Textarea::class, 'f_text'),
    ]);

    $tables = [
        'object_store_TC',
        'object_query_TC',
        'object_localized_data_TC',
        'object_localized_query_TC_de',
    ];
    foreach ($tables as $table) {
        expect(schemaColumns($table)['f_text'])->toBe('longtext', $table)
            ->and(schemaIndexes($table))->toBe($indexes, $table);
    }
})->with([
    'and the index is gone' => [
        [],
        [],
    ],
    'and the index keeps the other fields' => [
        ['f_a', 'f_b'],
        ['c_index_both' => 'f_a,f_b'],
    ],
]);

it('keeps the composite index of a field that changes its case', function () {
    $class = createSchemaClass('TC', 'TableChange');
    $class->setCompositeIndices(schemaCompositeIndexes(['f_a', 'f_b']));
    saveSchemaFields($class, [
        schemaField(Data\Input::class, 'f_a'),
        schemaField(Data\Input::class, 'f_b'),
    ]);

    $class->setCompositeIndices(schemaCompositeIndexes(['f_a', 'f_B']));
    $statements = countStatements(fn () => saveSchemaFields($class, [
        schemaField(Data\Input::class, 'f_a'),
        schemaField(Data\Input::class, 'f_B'),
    ]), 'Com_alter_table');

    expect(schemaIndexes('object_store_TC'))->toBe(['c_index_both' => 'f_a,f_B'])
        // 1 for each of the store, query and localized tables and 1 for the default class name
        ->and($statements)->toBe(3 + count(Tool::getValidLanguages()) + 1);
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
