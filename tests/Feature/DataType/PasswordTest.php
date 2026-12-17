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
use Defuse\Crypto\Crypto;
use Defuse\Crypto\Key;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\Data\BlockElement;
use OpenDxp\Model\DataObject\Fieldcollection\Data\TestFieldTypesItem;
use OpenDxp\Model\DataObject\Objectbrick\Data\TestFieldTypesBrick;
use OpenDxp\Model\DataObject\Objectbrick\Data\TestI18nBrick;
use OpenDxp\Model\DataObject\TestFieldTypes;
use OpenDxp\Model\Element\ValidationException;
use OpenDxp\Test\Elements;
use OpenDxp\Tests\Factory\TestClassificationFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

dataset('password fields', [
    'a field' => [
        fn (TestFieldTypes $object, string $password) => $object->setPassword($password),
        fn (TestFieldTypes $object) => $object->getPassword(),
    ],
    'a block' => [
        fn (TestFieldTypes $object, string $password) => $object->setBlock([
            ['blockPassword' => new BlockElement('blockPassword', 'password', $password)],
        ]),
        fn (TestFieldTypes $object) => $object->getBlock()[0]['blockPassword']->getData(),
    ],
    'a localized field in a block' => [
        fn (TestFieldTypes $object, string $password) => $object->setBlock(
            $object->getClass()->getFieldDefinition('block')->getDataFromEditmode(
                [[
                    'data' => [
                        'blockConsent' => false,
                        'blockHotspotimage' => [
                            'id' => null,
                            'hotspots' => [],
                            'marker' => [],
                            'crop' => [],
                        ],
                        'blockStructuredTable' => [],
                        'localizedfields' => ['en' => ['blockLpassword' => $password]],
                    ],
                ]],
                $object,
            ),
        ),
        fn (TestFieldTypes $object) => $object
            ->getBlock()[0]['localizedfields']
            ->getData()
            ->getLocalizedValue('blockLpassword', 'en'),
    ],
    'a localized field' => [
        fn (TestFieldTypes $object, string $password) => $object->setLpassword($password, 'en'),
        fn (TestFieldTypes $object) => $object->getLpassword('en'),
    ],
    'a field collection' => [
        fn (TestFieldTypes $object, string $password) => $object
            ->getMyfieldcollection()
            ->get(0)
            ->setItemPassword($password),
        fn (TestFieldTypes $object) => $object->getMyfieldcollection()->get(0)->getItemPassword(),
    ],
    'a localized field in a field collection' => [
        fn (TestFieldTypes $object, string $password) => $object
            ->getMyfieldcollection()
            ->get(0)
            ->setItemLpassword($password, 'en'),
        fn (TestFieldTypes $object) => $object->getMyfieldcollection()->get(0)->getItemLpassword('en'),
    ],
    'a localized field in an object brick' => [
        fn (TestFieldTypes $object, string $password) => $object
            ->getMybricks()
            ->getTestI18nBrick()
            ->setBrickLpassword($password, 'en'),
        fn (TestFieldTypes $object) => $object->getMybricks()->getTestI18nBrick()->getBrickLpassword('en'),
    ],
    'an object brick' => [
        fn (TestFieldTypes $object, string $password) => $object
            ->getMybricks()
            ->getTestFieldTypesBrick()
            ->setBrickPassword($password),
        fn (TestFieldTypes $object) => $object->getMybricks()->getTestFieldTypesBrick()->getBrickPassword(),
    ],
]);

function createObjectWithPasswordContainers(): TestFieldTypes
{
    $object = TestFieldTypesFactory::new()
        ->withObjectbrick('mybricks', TestFieldTypesBrick::class, ['brickInput' => 'brickinput1'])
        ->withObjectbrick('mybricks', TestI18nBrick::class, [])
        ->withFieldcollection('myfieldcollection', new TestFieldTypesItem())
        ->create();

    return Elements::refresh($object);
}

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

it('stores a new draft password encrypted and loads it back', function (
    Closure $setPassword,
    Closure $getPassword,
) {
    $object = createObjectWithPasswordContainers();
    $setPassword($object, 'n3w$ecret!');

    $stored = stream_get_contents($object->saveVersion()->getFileStream());
    $draft = Elements::refresh($object)->getLatestVersion()->loadData();

    expect($stored)
        ->not->toContain('n3w$ecret!')
        ->and($getPassword($draft))
        ->toBe('n3w$ecret!');
})->with('password fields');

it('refuses to publish a draft with a password below the minimum length', function () {
    $object = TestFieldTypesFactory::createOne(['published' => true]);
    $object->setPassword('short');
    $object->saveVersion();

    $draft = Elements::refresh($object)->getLatestVersion()->loadData();
    $draft
        ->getClass()
        ->getFieldDefinition('password')
        ->setMinimumLength(12);

    expect(fn () => $draft->save())->toThrow(ValidationException::class, 'is not at least 12 characters');
})->after(function () {
    ClassDefinition::getByName('TestFieldTypes')
        ->getFieldDefinition('password')
        ->setMinimumLength(null);
});

it('keeps the stored password when a draft holds a password encrypted with another secret', function (
    Closure $setPassword,
    Closure $getPassword,
) {
    $object = createObjectWithPasswordContainers();
    $setPassword($object, 'old$ecret!');
    $object->save();

    $encrypted = Crypto::encrypt('n3w$ecret!', Key::createNewRandomKey());
    $setPassword($object, 'opendxp-password-version:' . $encrypted);
    $object->saveVersion();
    $draft = Elements::refresh($object)->getLatestVersion()->loadData();
    $draft->setOmitMandatoryCheck(true);

    expect(fn () => $draft->save())->toThrow(ValidationException::class, 'is no longer valid');

    $stored = $getPassword(Elements::refresh($object));
    expect(password_verify('old$ecret!', $stored))->toBeTrue();
})->with('password fields');

it('keeps a text that holds the encrypted password of another draft as it is', function () {
    $owner = TestFieldTypesFactory::createOne(['published' => true]);
    $owner->setPassword('n3w$ecret!');
    preg_match(
        '/opendxp-password-version:[0-9a-f]+/',
        stream_get_contents($owner->saveVersion()->getFileStream()),
        $match,
    );
    $other = TestFieldTypesFactory::createOne(['published' => true]);
    $other->setTextarea($match[0]);
    $other->saveVersion();

    $draft = Elements::refresh($other)->getLatestVersion()->loadData();

    expect($draft->getTextarea())->toBe($match[0]);
});

it('publishes a new draft password as a hash', function () {
    $object = TestFieldTypesFactory::createOne(['published' => true]);
    $object->setPassword('n3w$ecret!');
    $object->saveVersion();

    Elements::refresh($object)->getLatestVersion()->loadData()->save();

    $stored = Elements::refresh($object)->getPassword();
    expect(password_verify('n3w$ecret!', $stored))->toBeTrue();
});
