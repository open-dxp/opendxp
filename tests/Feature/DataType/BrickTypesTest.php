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

use OpenDxp\Model\DataObject\Objectbrick\Data\TestFieldTypesBrick;
use OpenDxp\Model\DataObject\Objectbrick\Data\TestI18nBrick;
use OpenDxp\Model\DataObject\Objectbrick\Data\TestTextBrick;
use OpenDxp\Test\Elements;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

it('loads the bricks an object has out of three allowed types', function (array $bricks) {
    $factory = TestFieldTypesFactory::new();
    foreach ($bricks as $class => $values) {
        $factory = $factory->withObjectbrick('mybricks', $class, $values);
    }

    $loaded = Elements::refresh($factory->create())->getMybricks();

    expect($loaded->getAllowedBrickTypes())->toHaveCount(3)
        ->and(array_map(get_class(...), $loaded->getItems()))->toEqualCanonicalizing(array_keys($bricks));
    foreach ($loaded->getItems() as $brick) {
        foreach ($bricks[$brick::class] as $field => $value) {
            expect($brick->get($field))->toBe($value);
        }
    }
})->with([
    'none' => [[]],
    'one' => [[TestTextBrick::class => ['text' => 'one']]],
    'two' => [[TestFieldTypesBrick::class => ['brickinput' => 'first'], TestTextBrick::class => ['text' => 'second']]],
    'all' => [[
        TestFieldTypesBrick::class => ['brickinput' => 'first'],
        TestI18nBrick::class => [],
        TestTextBrick::class => ['text' => 'third'],
    ]],
]);

it('loads a brick that was added, changed or removed later', function () {
    $object = TestFieldTypesFactory::new()
        ->withObjectbrick('mybricks', TestFieldTypesBrick::class, ['brickinput' => 'before'])
        ->create();

    $object = Elements::refresh($object);
    $object->getMybricks()->getTestFieldTypesBrick()->setBrickinput('after');
    $text = new TestTextBrick($object);
    $text->setText('added');
    $object->getMybricks()->setTestTextBrick($text);
    $object->save();
    $object = Elements::refresh($object);

    expect($object->getMybricks()->getTestFieldTypesBrick()->getBrickinput())->toBe('after')
        ->and($object->getMybricks()->getTestTextBrick()->getText())->toBe('added');

    $object->getMybricks()->getTestFieldTypesBrick()->setDoDelete(true);
    $object->save();
    $bricks = Elements::refresh($object)->getMybricks();

    expect($bricks->getTestFieldTypesBrick())->toBeNull()
        ->and($bricks->getTestTextBrick()->getText())->toBe('added');
});

it('asks once which brick types an object has', function () {
    $object = TestFieldTypesFactory::createOne();
    $field = $object->getClass()->getFieldDefinition('mybricks');

    expect(countStatements(static fn () => $field->load($object), 'Com_select'))->toBe(1);
});
