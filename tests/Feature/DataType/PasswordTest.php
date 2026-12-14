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

use Closure;
use OpenDxp\Model\DataObject\Data\BlockElement;
use OpenDxp\Model\DataObject\Data\Link;
use OpenDxp\Model\DataObject\Objectbrick\Data\TestFieldTypesBrick;
use OpenDxp\Model\DataObject\TestFieldTypes;
use OpenDxp\Model\Element\ValidationException;
use OpenDxp\Test\Elements;
use OpenDxp\Tests\Factory\TestClassificationFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

it('stores a password as a hash and not as the password', function () {
    $object = TestFieldTypesFactory::createOne(['password' => 'sEcret$%!1']);

    $stored = Elements::refresh($object)->getPassword();

    expect($stored)
        ->not->toBe('sEcret$%!1')
        ->and(password_verify('sEcret$%!1', $stored))
        ->toBeTrue();
});

it('stores a password in a block as a hash', function () {
    $object = TestFieldTypesFactory::createOne([
        'block' => [
            ['blockPassword' => new BlockElement('blockPassword', 'password', 'sEcret$%!1')],
        ],
    ]);

    $stored = Elements::refresh($object)->getBlock()[0]['blockPassword']->getData();

    expect(password_verify('sEcret$%!1', $stored))->toBeTrue();
});

it('stores a password in a classification store as a hash', function () {
    $object = TestClassificationFactory::new()
        ->withClassificationValues(
            'specifications',
            storeGroup('values'),
            [
                'input' => 'Text',
                'password' => 'sEcret$%!1',
            ],
        )
        ->create();

    $stored = Elements::refresh($object)->getSpecifications()->getLocalizedKeyValue(
        storeGroup('values')->getId(),
        storeKey('password')->getId(),
    );

    expect(password_verify('sEcret$%!1', $stored))->toBeTrue();
});

it('sends the editor no password hash', function () {
    $object = TestFieldTypesFactory::createOne(['password' => 'sEcret$%!1']);
    $field = $object->getClass()->getFieldDefinition('password');

    $sent = $field->getDataForEditmode($object->getPassword(), $object);

    expect($sent)->not->toContain($object->getPassword());
});

it('keeps the password of a block when the editor sends it back unchanged', function () {
    $object = TestFieldTypesFactory::createOne([
        'block' => [
            ['blockPassword' => new BlockElement('blockPassword', 'password', 'sEcret$%!1')],
        ],
    ]);
    $block = $object->getClass()->getFieldDefinition('block');
    $sent = $block->getFieldDefinition('blockPassword')->getDataForEditmode(
        $object->getBlock()[0]['blockPassword']->getData(),
        $object,
    );

    $object->setBlock($block->getDataFromEditmode([['data' => ['blockPassword' => $sent], 'oIndex' => 0]], $object));
    $object->save();

    $stored = Elements::refresh($object)->getBlock()[0]['blockPassword']->getData();
    expect(password_verify('sEcret$%!1', $stored))->toBeTrue();
});

it('takes a new password from the editor', function () {
    $object = TestFieldTypesFactory::createOne();
    $field = $object->getClass()->getFieldDefinition('password');

    expect($field->getDataFromEditmode('n3wSecret', $object))->toBe('n3wSecret');
});

it('refuses a password the editor sends encrypted with another key', function () {
    $object = TestFieldTypesFactory::createOne();
    $field = $object->getClass()->getFieldDefinition('password');

    expect(fn () => $field->getDataFromEditmode('opendxp-password:def5020011', $object))
        ->toThrow(ValidationException::class);
});

it('sends the version comparison no password hash', function () {
    $object = TestFieldTypesFactory::createOne(['password' => 'sEcret$%!1']);
    $field = $object->getClass()->getFieldDefinition('password');

    $sent = $field->getDiffDataForEditMode($object->getPassword(), $object);

    expect($sent[0]['data'])->not->toContain($object->getPassword());
});

it('keeps the password when the version comparison sends it back', function () {
    $object = TestFieldTypesFactory::createOne(['password' => 'sEcret$%!1']);
    $field = $object->getClass()->getFieldDefinition('password');
    $sent = $field->getDiffDataForEditMode($object->getPassword(), $object);

    expect($field->getDiffDataFromEditmode($sent, $object))->toBe($object->getPassword());
});

it('exports no password hash', function () {
    $object = TestFieldTypesFactory::createOne(['password' => 'sEcret$%!1']);
    $field = $object->getClass()->getFieldDefinition('password');

    expect($field->getForCsvExport($object))->toBe('******');
});

it('stores no plain password in a version', function (Closure $setPassword) {
    $link = new Link();
    $link->setDirect('https://www.opendxp.io/');

    $object = TestFieldTypesFactory::new()
        ->withLocalizedValues('llink', ['en' => $link])
        ->withObjectbrick('mybricks', TestFieldTypesBrick::class, ['brickInput' => 'brickinput1'])
        ->create();

    $object = Elements::refresh($object);
    $setPassword($object, 'n3w$ecret!');

    $stored = stream_get_contents($object->saveVersion()->getFileStream());

    expect($stored)->not->toContain('n3w$ecret!');
})->with([
    'a field' => [
        fn (TestFieldTypes $object, string $password) => $object->setPassword($password),
    ],
    'a block' => [
        fn (TestFieldTypes $object, string $password) => $object->setBlock([
            ['blockPassword' => new BlockElement('blockPassword', 'password', $password)],
        ]),
    ],
    'a localized field' => [
        fn (TestFieldTypes $object, string $password) => $object->setLpassword($password, 'en'),
    ],
    'an object brick' => [
        fn (TestFieldTypes $object, string $password) => $object
            ->getMybricks()
            ->getTestFieldTypesBrick()
            ->setBrickPassword($password),
    ],
]);
