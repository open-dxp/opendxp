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

use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Input;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Objectbricks;
use OpenDxp\Model\DataObject\ClassDefinition\Layout\Panel;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\DataObject\Listing\Concrete as Listing;
use OpenDxp\Model\DataObject\Objectbrick;
use OpenDxp\Test\Elements;

function createBikeClass(): void
{
    $layout = new Panel();
    $fieldNames = [
        'bricks',
        'extras',
    ];
    foreach ($fieldNames as $name) {
        $field = new Objectbricks();
        $field->setName($name);
        $layout->addChild($field);
    }

    $class = new ClassDefinition();
    $class->setId('MOVBIKE');
    $class->setName('MoveBike');
    $class->setAllowInherit(true);
    $class->setLayoutDefinitions($layout);
    $class->save(true);
}

function createMotorBrick(): void
{
    $power = new Input();
    $power->setName('power');
    $layout = new Panel();
    $layout->addChild($power);

    $brick = new Objectbrick\Definition();
    $brick->setKey('MoveMotor');
    $brick->setLayoutDefinitions($layout);
    $brick->save();
}

function allowMotorIn(string ...$fieldNames): void
{
    $brick = Objectbrick\Definition::getByKey('MoveMotor');
    $brick->setClassDefinitions(array_map(
        static fn (string $fieldName): array => [
            'classname' => 'MoveBike',
            'fieldname' => $fieldName,
        ],
        $fieldNames,
    ));
    $brick->save();
}

function createBike(string $key, int $parentId): Concrete
{
    $bike = new ('OpenDxp\Model\DataObject\MoveBike')();
    $bike->setKey($key);
    $bike->setParentId($parentId);
    $bike->setPublished(true);

    return $bike;
}

function setMotor(Concrete $bike, string $fieldName, string $power): void
{
    $motor = new ('OpenDxp\Model\DataObject\Objectbrick\Data\MoveMotor')($bike);
    $motor->setPower($power);

    $bike->get($fieldName)->setMoveMotor($motor);
}

/**
 * Creates a parent with the brick and a child that inherits it. The brick then moves to another field.
 */
function moveMotorOfParent(): void
{
    $parent = createBike('a-parent', parentId: 1);
    setMotor($parent, 'bricks', '250 W');
    $parent->save();
    createBike('b-child', parentId: $parent->getId())->save();

    allowMotorIn('extras');

    $parent = Elements::refresh($parent);
    setMotor($parent, 'extras', '500 W');
    $parent->save();
}

/**
 * @return list<string>
 */
function findBikeKeys(string $condition): array
{
    /** @var Listing $listing */
    $listing = new ('OpenDxp\Model\DataObject\MoveBike\Listing')();
    $listing->addObjectbrick('MoveMotor');
    $listing->setOrderKey('key');
    $listing->setCondition($condition);

    return array_map(static fn (Concrete $bike): string => $bike->getKey(), $listing->load());
}

beforeEach(function () {
    createBikeClass();
    createMotorBrick();
    allowMotorIn('bricks', 'extras');
});

afterEach(function () {
    Objectbrick\Definition::getByKey('MoveMotor')?->delete();
    ClassDefinition::getById('MOVBIKE')?->delete();
});

it('lists every object once after its brick moved to another field', function () {
    moveMotorOfParent();

    expect(findBikeKeys('MoveMotor.id IS NOT NULL'))->toBe([
        'a-parent',
        'b-child',
    ]);
});

it('finds an object and its child by the value of a moved brick', function () {
    moveMotorOfParent();

    expect(findBikeKeys("MoveMotor.power = '500 W'"))->toBe([
        'a-parent',
        'b-child',
    ]);
});

it('finds an object by its brick in each of two fields', function () {
    $bike = createBike('two-motors', parentId: 1);
    setMotor($bike, 'bricks', '250 W');
    setMotor($bike, 'extras', '500 W');

    $bike->save();

    expect(findBikeKeys("MoveMotor.power = '250 W'"))
        ->toBe(['two-motors'])
        ->and(findBikeKeys("MoveMotor.power = '500 W'"))
        ->toBe(['two-motors']);
});

it('finds the descendants by the moved brick in the field that allows it now', function () {
    $parent = createBike('a-parent', parentId: 1);
    setMotor($parent, 'bricks', '250 W');
    $parent->save();
    $child = createBike('b-child', parentId: $parent->getId());
    $child->save();
    createBike('c-grandchild', parentId: $child->getId())->save();
    allowMotorIn('extras');

    $parent = Elements::refresh($parent);
    setMotor($parent, 'extras', '500 W');
    $parent->save();

    expect(findBikeKeys("(MoveMotor.power = '500 W' AND MoveMotor.fieldname = 'extras')"))
        ->toBe([
            'a-parent',
            'b-child',
            'c-grandchild',
        ])
        ->and(findBikeKeys("MoveMotor.fieldname = 'bricks'"))
        ->toBe([]);
});

it('keeps the value of a child with its own moved brick', function () {
    $parent = createBike('a-parent', parentId: 1);
    setMotor($parent, 'bricks', '250 W');
    $parent->save();
    $child = createBike('b-child', parentId: $parent->getId());
    $child->save();
    allowMotorIn('extras');
    $child = Elements::refresh($child);
    setMotor($child, 'extras', '750 W');
    $child->save();

    $parent = Elements::refresh($parent);
    setMotor($parent, 'extras', '500 W');
    $parent->save();

    expect(findBikeKeys("MoveMotor.power = '750 W'"))
        ->toBe(['b-child'])
        ->and(findBikeKeys('MoveMotor.id IS NOT NULL'))
        ->toBe([
            'a-parent',
            'b-child',
        ]);
});

it('finds a child by its own value after the brick moved to another field and back', function () {
    $parent = createBike('a-parent', parentId: 1);
    setMotor($parent, 'bricks', '250 W');
    $parent->save();
    $child = createBike('b-child', parentId: $parent->getId());
    setMotor($child, 'bricks', '750 W');
    $child->save();
    allowMotorIn('extras');
    $parent = Elements::refresh($parent);
    setMotor($parent, 'extras', '500 W');
    $parent->save();
    allowMotorIn('bricks');

    $parent = Elements::refresh($parent);
    setMotor($parent, 'bricks', '250 W');
    $parent->save();

    expect(findBikeKeys("MoveMotor.power = '750 W'"))->toBe(['b-child']);
});
