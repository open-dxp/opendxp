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
use OpenDxp\Model\DataObject\ClassDefinition\Data\Objectbricks;
use OpenDxp\Model\DataObject\Objectbrick;

afterEach(function () {
    Objectbrick\Definition::getByKey('SpellElectric')?->delete();
    ClassDefinition::getById('SPELLBIKE')?->delete();
});

it('stores the spelling of the class and writes its container when the brick is saved', function () {
    createSchemaClass('SPELLBIKE', 'SpellBike', ['SpellElectric']);
    createSchemaBrick('SpellElectric', 'SpellBike');
    storeBrickClassSpelling('SpellElectric', 'SpellBike', 'bricks', 'Spellbike');
    unlink(OPENDXP_CLASS_DEFINITION_DIRECTORY . '/DataObject/SpellBike/Bricks.php');

    Objectbrick\Definition::getByKey('SpellElectric')->save();

    expect(Objectbrick\Definition::getByKey('SpellElectric')->getClassDefinitions())
        ->toBe([['classname' => 'SpellBike', 'fieldname' => 'bricks']])
        ->and(OPENDXP_CLASS_DEFINITION_DIRECTORY . '/DataObject/SpellBike/Bricks.php')->toBeFile();
});

it('keeps the brick tables when an entry in another spelling goes and another field still uses the brick', function () {
    $layout = localizedTextLayout();
    foreach (['bricks', 'bricks2'] as $name) {
        $field = new Objectbricks();
        $field->setName($name);
        $field->setAllowedTypes(['SpellElectric']);
        $layout->addChild($field);
    }
    $class = new ClassDefinition();
    $class->setId('SPELLBIKE');
    $class->setName('SpellBike');
    $class->setLayoutDefinitions($layout);
    $class->save(true);
    $brick = createSchemaBrick('SpellElectric', 'SpellBike');
    $brick->setClassDefinitions([
        ['classname' => 'SpellBike', 'fieldname' => 'bricks'],
        ['classname' => 'SpellBike', 'fieldname' => 'bricks2'],
    ]);
    $brick->save();
    storeBrickClassSpelling('SpellElectric', 'SpellBike', 'bricks', 'Spellbike');

    $brick = Objectbrick\Definition::getByKey('SpellElectric');
    $brick->setClassDefinitions([['classname' => 'SpellBike', 'fieldname' => 'bricks2']]);
    $brick->save();

    expect(Db::get()->fetchOne("SHOW TABLES LIKE 'object_brick_store_SpellElectric_SPELLBIKE'"))
        ->toBe('object_brick_store_SpellElectric_SPELLBIKE')
        ->and(ClassDefinition::getById('SPELLBIKE')->getFieldDefinition('bricks2')->getAllowedTypes())
        ->toContain('SpellElectric');
});
