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

use Exception;
use OpenDxp\Db;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\Objectbrick;

afterEach(function () {
    ClassDefinition::getByName('TestFieldTypesRenamed')?->rename('TestFieldTypes');
    Objectbrick\Definition::getByKey('RenameElectric')?->delete();
    ClassDefinition::getById('RENBIKE')?->delete();
});

it('finds a class under the name it was renamed to', function () {
    $class = ClassDefinition::getByName('TestFieldTypes');

    $class->rename('TestFieldTypesRenamed');

    expect(ClassDefinition::getByName('TestFieldTypesRenamed'))
        ->toBeInstanceOf(ClassDefinition::class)
        ->and(ClassDefinition::getByName('TestFieldTypes'))
        ->toBeNull();
});

it('renames a class in the object bricks that name it, so they save again', function () {
    createSchemaClass('RENBIKE', 'RenameBike', ['RenameElectric']);
    createSchemaBrick('RenameElectric', 'RenameBike');

    ClassDefinition::getById('RENBIKE')->rename('RenameBikeRenamed');

    $brick = Objectbrick\Definition::getByKey('RenameElectric');

    expect($brick->getClassDefinitions())
        ->toBe([['classname' => 'RenameBikeRenamed', 'fieldname' => 'bricks']])
        ->and(fn () => $brick->save())
        ->not->toThrow(Exception::class);
});

it('keeps the brick data of a class whose name changes only in case', function () {
    createSchemaClass('RENBIKE', 'RenameBike', ['RenameElectric']);
    createSchemaBrick('RenameElectric', 'RenameBike');

    ClassDefinition::getById('RENBIKE')->rename('Renamebike');

    expect(Db::get()->fetchOne("SHOW TABLES LIKE 'object_brick_store_RenameElectric_RENBIKE'"))
        ->toBe('object_brick_store_RenameElectric_RENBIKE');
});

it('renames a class in a brick that names it in another case', function () {
    createSchemaClass('RENBIKE', 'RenameBike', ['RenameElectric']);
    createSchemaBrick('RenameElectric', 'RenameBike');
    storeBrickClassSpelling('RenameElectric', 'RenameBike', 'bricks', 'Renamebike');

    ClassDefinition::getById('RENBIKE')->rename('RenameScooter');

    expect(Objectbrick\Definition::getByKey('RenameElectric')->getClassDefinitions())
        ->toBe([['classname' => 'RenameScooter', 'fieldname' => 'bricks']]);
});

it('writes the brick container of a class whose name changes only in case', function () {
    createSchemaClass('RENBIKE', 'RenameBike', ['RenameElectric']);
    createSchemaBrick('RenameElectric', 'RenameBike');

    ClassDefinition::getById('RENBIKE')->rename('Renamebike');

    expect(OPENDXP_CLASS_DEFINITION_DIRECTORY . '/DataObject/Renamebike/Bricks.php')->toBeFile();
});
