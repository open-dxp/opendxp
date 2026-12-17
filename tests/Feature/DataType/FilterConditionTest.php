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

namespace OpenDxp\Tests\Feature\DataType;

use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\Data\RgbaColor;
use OpenDxp\Model\DataObject\TestFieldTypes;
use OpenDxp\Model\DataObject\TestProduct;
use OpenDxp\Test\Factory\TestCategoryFactory;
use OpenDxp\Test\Factory\TestProductFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

/**
 * @return list<int>
 */
function idsFilteredBy(string $field, mixed $value, string $operator): array
{
    $condition = ClassDefinition::getByName('TestFieldTypes')->getFieldDefinition($field)->getFilterConditionExt($value, $operator, ['name' => $field]);

    return TestFieldTypes::getList(['condition' => $condition])->loadIdList();
}

it('matches an underscore literally in text filters', function () {
    $match = TestFieldTypesFactory::createOne(['input' => 'a_b']);
    TestFieldTypesFactory::createOne(['input' => 'axb']);

    expect(idsFilteredBy('input', 'a_b', 'LIKE'))->toBe([$match->getId()]);
});

it('matches an underscore literally in select filters', function () {
    $match = TestFieldTypesFactory::createOne(['select' => 'a_b']);
    TestFieldTypesFactory::createOne(['select' => 'axb']);

    expect(idsFilteredBy('select', 'a_b', 'LIKE'))->toBe([$match->getId()]);
});

it('matches an underscore literally in multiselect filters', function () {
    $match = TestFieldTypesFactory::createOne(['multiselect' => ['a_b']]);
    TestFieldTypesFactory::createOne(['multiselect' => ['axb']]);

    expect(idsFilteredBy('multiselect', 'a_b', '='))->toBe([$match->getId()]);
});

it('matches an underscore literally in color filters', function () {
    TestFieldTypesFactory::createOne(['rgbaColor' => new RgbaColor(255, 0, 0, 255)]);

    expect(idsFilteredBy('rgbaColor', 'f_0', 'LIKE'))->toBe([]);
});

it('filters checkbox field with grid table prefix', function () {
    $checked = TestFieldTypesFactory::createOne(['checkbox' => true]);
    TestFieldTypesFactory::createOne(['checkbox' => false]);
    $listing = new TestFieldTypes\Listing();

    $condition = ClassDefinition::getByName('TestFieldTypes')->getFieldDefinition('checkbox')->getFilterCondition(
        1,
        '=',
        ['brickPrefix' => sprintf('%s.', $listing->getDao()->getTableName())],
    );
    $listing->setCondition($condition);

    expect($listing->loadIdList())->toBe([$checked->getId()]);
});

it('filters a relation of a class without inheritance by the relation alone', function () {
    $target = TestFieldTypesFactory::createOne();
    $owner = TestFieldTypesFactory::createOne(['objects' => [$target]]);
    TestFieldTypesFactory::createOne();
    $listing = new TestFieldTypes\Listing();

    ClassDefinition::getByName('TestFieldTypes')->getFieldDefinition('objects')->addListingFilter($listing, $target);

    // MySQL runs the subquery as a semi-join only without a UNION; with one it checks every row of the class.
    expect($listing->getCondition())->not->toContain('UNION')
        ->and($listing->loadIdList())->toBe([$owner->getId()]);
});

it('filters a relation of a class with inheritance including the children that inherit it', function () {
    $target = TestCategoryFactory::createOne();
    $parent = TestProductFactory::createOne(['accessories' => [$target]]);
    $child = TestProductFactory::new()->withParent($parent)->create();
    TestProductFactory::createOne();
    $listing = new TestProduct\Listing();

    ClassDefinition::getByName('TestProduct')->getFieldDefinition('accessories')->addListingFilter($listing, $target);

    expect($listing->loadIdList())->toEqualCanonicalizing([$parent->getId(), $child->getId()]);
});
