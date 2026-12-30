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
use OpenDxp\Model\DataObject\ClassDefinition\Data\Input;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\Element\ValidationException;

beforeEach(function () {
    $field = new Input();
    $field->setName('code');
    $field->setUnique(true);
    $class = createSchemaClass('UC', 'UniqueConflict');
    $class->getFieldDefinition('localizedfields')->addChild($field);
    $class->save();
});

afterEach(function () {
    foreach (Db::get()->fetchFirstColumn("SELECT id FROM objects WHERE classId = 'UC'") as $id) {
        Concrete::getById($id, ['force' => true])?->delete();
    }
    ClassDefinition::getById('UC')?->delete();
});

function uniqueConflictObject(string $key, ?string $code): Concrete
{
    $object = new ('OpenDxp\\Model\\DataObject\\UniqueConflict')();
    $object->setParentId(1);
    $object->setKey($key);
    $object->setCode($code, 'de');

    return $object;
}

it('refuses a new object with the unique localized value of another object', function () {
    uniqueConflictObject('first', 'same')->save();

    expect(fn () => uniqueConflictObject('second', 'same')->save())
        ->toThrow(ValidationException::class, 'unique constraint violation')
        ->and(Db::get()->fetchFirstColumn("SELECT `key` FROM objects WHERE classId = 'UC'"))->toBe(['first']);
});

it('saves several objects without a unique localized value', function (?string $code) {
    uniqueConflictObject('first', $code)->save();
    uniqueConflictObject('second', $code)->save();

    expect((int) Db::get()->fetchOne("SELECT COUNT(*) FROM object_localized_data_UC WHERE language = 'de'"))->toBe(2);
})->with([
    'null' => [null],
    'empty' => [''],
]);

it('saves an unchanged object again', function () {
    $object = uniqueConflictObject('first', 'same');
    $object->save();
    $object->getLocalizedfields()->markAllLanguagesAsDirty();
    $object->save();

    expect(Db::get()->fetchFirstColumn("SELECT code FROM object_localized_data_UC WHERE language = 'de'"))
        ->toBe(['same']);
});

it('refuses the unique value of another object for a language that an existing object has no row for', function () {
    uniqueConflictObject('first', 'same')->save();
    $object = uniqueConflictObject('second', 'other');
    $object->save();
    Db::get()->delete('object_localized_data_UC', ['ooo_id' => $object->getId()]);

    $object->setCode('same', 'de');

    expect(fn () => $object->save())->toThrow(ValidationException::class, 'unique constraint violation');
});
