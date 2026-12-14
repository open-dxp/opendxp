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

namespace OpenDxp\Tests\Feature\Tool;

use __PHP_Incomplete_Class;
use ArrayObject;
use OpenDxp\Test\Serialization\UntrustedObject;
use OpenDxp\Test\Settings;
use OpenDxp\Tests\Application\Serialization\LegacyValue;
use OpenDxp\Tests\Application\Serialization\TypedValue;
use OpenDxp\Tests\Application\Serialization\WakingValue;
use OpenDxp\Tool\ClassNotAllowedException;
use OpenDxp\Tool\SerializationScope;
use OpenDxp\Tool\Serialize;
use TypeError;

afterEach(fn () => UntrustedObject::clear());

/**
 * Returns a value in the legacy C: format of the Serializable interface.
 */
function legacySerialized(mixed $value): string
{
    $payload = serialize($value);

    return sprintf('C:%d:"%s":%d:{%s}', strlen(LegacyValue::class), LegacyValue::class, strlen($payload), $payload);
}

function allowClasses(SerializationScope $scope, string ...$classes): void
{
    Settings::override(['serialization' => [$scope->value => ['allowed_classes' => array_fill_keys($classes, true)]]]);
}

dataset('scopes returning null', [
    'the admin session token' => [SerializationScope::Authentication],
    'a TmpStore entry' => [SerializationScope::TmpStore],
]);

dataset('scopes reporting disallowed classes', [
    'a block' => [SerializationScope::Block],
    'an editable' => [SerializationScope::Editable],
    'asset custom settings' => [SerializationScope::AssetCustomSettings],
]);

it('returns null for a disallowed class', function (SerializationScope $scope) {
    $value = Serialize::unserializeWithScope($scope, serialize([new UntrustedObject()]));

    expect($value)
        ->toBeNull()
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
})->with('scopes returning null');

it('returns null for an allowed class that does not exist', function (SerializationScope $scope) {
    allowClasses($scope, 'App\\Missing');

    $value = Serialize::unserializeWithScope($scope, 'a:1:{i:0;O:11:"App\\Missing":0:{}}');

    expect($value)->toBeNull();
})->with('scopes returning null');

it('returns null for a disallowed class that names an allowed class', function (SerializationScope $scope) {
    allowClasses($scope, 'App\\Good');

    $value = Serialize::unserializeWithScope(
        $scope,
        'O:8:"App\\Evil":1:{s:27:"__PHP_Incomplete_Class_Name";s:8:"App\\Good";}',
    );

    expect($value)->toBeNull();
})->with('scopes returning null');

it('returns null for a disallowed class with a class name that is not a string', function (SerializationScope $scope) {
    $value = Serialize::unserializeWithScope(
        $scope,
        'O:8:"App\\Evil":1:{s:27:"__PHP_Incomplete_Class_Name";O:1:"X":0:{}}',
    );

    expect($value)->toBeNull();
})->with('scopes returning null');

it('returns null for a disallowed class in a typed property', function (SerializationScope $scope) {
    allowClasses($scope, TypedValue::class);

    $value = Serialize::unserializeWithScope($scope, serialize(new TypedValue(new UntrustedObject())));

    expect($value)
        ->toBeNull()
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
})->with('scopes returning null');

it('returns null for a disallowed class used when an allowed class wakes up', function (SerializationScope $scope) {
    allowClasses($scope, WakingValue::class);

    $value = Serialize::unserializeWithScope($scope, serialize(new WakingValue(new UntrustedObject())));

    expect($value)
        ->toBeNull()
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
})->with('scopes returning null');

it('returns null for a disallowed class inside an allowed class in the legacy format', function () {
    allowClasses(SerializationScope::TmpStore, LegacyValue::class);
    $data = sprintf('a:1:{s:5:"value";%s}', legacySerialized(new UntrustedObject()));

    $value = Serialize::unserializeWithScope(SerializationScope::TmpStore, $data);

    expect($value)
        ->toBeNull()
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
});

it('returns null for a disallowed class in an array containing itself', function () {
    $values = [new UntrustedObject()];
    $values[] = &$values;

    $value = Serialize::unserializeWithScope(SerializationScope::TmpStore, serialize($values));

    expect($value)->toBeNull();
});

it('reports a disallowed class once', function (SerializationScope $scope) {
    allowClasses($scope, ArrayObject::class);
    $data = serialize(new ArrayObject([
        new UntrustedObject(),
        new UntrustedObject(),
    ]));

    $deprecations = deprecationsTriggeredBy(fn () => Serialize::unserializeWithScope($scope, $data));

    expect($deprecations)->toBe([disallowedClassDeprecation(UntrustedObject::class, $scope)]);
})->with('scopes reporting disallowed classes');

it('reports a class with allowed_classes set to false', function (SerializationScope $scope) {
    Settings::override([
        'serialization' => [$scope->value => ['allowed_classes' => [UntrustedObject::class => false]]],
    ]);
    $data = serialize(new UntrustedObject());

    $deprecations = deprecationsTriggeredBy(fn () => Serialize::unserializeWithScope($scope, $data));

    expect($deprecations)->toBe([disallowedClassDeprecation(UntrustedObject::class, $scope)]);
})->with('scopes reporting disallowed classes');

it('unserializes an enum without a deprecation', function (SerializationScope $scope) {
    $value = null;

    $deprecations = deprecationsTriggeredBy(function () use ($scope, &$value) {
        $value = Serialize::unserializeWithScope($scope, serialize([SerializationScope::Block]));
    });

    expect($deprecations)
        ->toBe([])
        ->and($value)
        ->toBe([SerializationScope::Block]);
})->with('scopes reporting disallowed classes');

it('reports a disallowed class in a typed property and keeps the object', function (SerializationScope $scope) {
    allowClasses($scope, TypedValue::class);
    $data = serialize(new TypedValue(new UntrustedObject()));
    $value = null;

    $deprecations = deprecationsTriggeredBy(function () use ($scope, $data, &$value) {
        $value = Serialize::unserializeWithScope($scope, $data);
    });

    expect($deprecations)
        ->toBe([disallowedClassDeprecation(UntrustedObject::class, $scope)])
        ->and($value->object)
        ->toBeInstanceOf(UntrustedObject::class);
})->with('scopes reporting disallowed classes');

it('reports a disallowed class used when an allowed class wakes up', function (SerializationScope $scope) {
    allowClasses($scope, WakingValue::class);
    $data = serialize(new WakingValue(new UntrustedObject()));
    $value = null;

    $deprecations = deprecationsTriggeredBy(function () use ($scope, $data, &$value) {
        $value = Serialize::unserializeWithScope($scope, $data);
    });

    expect($deprecations)
        ->toBe([disallowedClassDeprecation(UntrustedObject::class, $scope)])
        ->and($value->object)
        ->toBeInstanceOf(UntrustedObject::class);
})->with('scopes reporting disallowed classes');

it('rejects a disallowed class in a typed property in strict mode', function (SerializationScope $scope) {
    Settings::override([
        'serialization' => [
            'strict' => true,
            $scope->value => ['allowed_classes' => [TypedValue::class => true]],
        ],
    ]);
    $data = serialize(new TypedValue(new UntrustedObject()));

    expect(fn () => Serialize::unserializeWithScope($scope, $data))
        ->toThrow(
            ClassNotAllowedException::class,
            sprintf('Unserializing "%s" in scope "%s" is not allowed.', UntrustedObject::class, $scope->value),
        )
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
})->with('scopes reporting disallowed classes');

it('rejects a disallowed class inside an allowed object in strict mode', function (SerializationScope $scope) {
    Settings::override([
        'serialization' => [
            'strict' => true,
            $scope->value => ['allowed_classes' => [ArrayObject::class => true]],
        ],
    ]);
    $data = serialize(new ArrayObject([new UntrustedObject()]));

    expect(fn () => Serialize::unserializeWithScope($scope, $data))
        ->toThrow(
            ClassNotAllowedException::class,
            sprintf('Unserializing "%s" in scope "%s" is not allowed.', UntrustedObject::class, $scope->value),
        )
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
})->with('scopes reporting disallowed classes');

it('rejects a disallowed class inside an allowed class in the legacy format in strict mode', function () {
    Settings::override([
        'serialization' => [
            'strict' => true,
            SerializationScope::Block->value => ['allowed_classes' => [LegacyValue::class => true]],
        ],
    ]);
    $data = sprintf('a:1:{s:5:"value";%s}', legacySerialized(new UntrustedObject()));

    expect(fn () => Serialize::unserializeWithScope(SerializationScope::Block, $data))
        ->toThrow(
            ClassNotAllowedException::class,
            sprintf('Unserializing "%s" in scope "block" is not allowed.', UntrustedObject::class),
        )
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
});

it('reports a disallowed class in the legacy format without a warning', function () {
    $data = sprintf('a:1:{s:5:"value";%s}', legacySerialized('text'));
    $value = null;

    $errors = errorsTriggeredBy(function () use ($data, &$value) {
        $value = Serialize::unserializeWithScope(SerializationScope::Block, $data);
    });

    expect($errors)
        ->toBe([disallowedClassDeprecation(LegacyValue::class, SerializationScope::Block)])
        ->and($value['value'])
        ->toBeInstanceOf(LegacyValue::class);
});

it('throws the error of an allowed class when no class in the data is disallowed', function () {
    allowClasses(SerializationScope::Block, TypedValue::class, 'App\\Missing');
    $data = sprintf(
        'O:%d:"%s":1:{s:6:"object";O:11:"App\\Missing":0:{}}',
        strlen(TypedValue::class),
        TypedValue::class,
    );

    expect(fn () => Serialize::unserializeWithScope(SerializationScope::Block, $data))->toThrow(TypeError::class);
});

it('keeps an allowed class that does not exist as __PHP_Incomplete_Class without a deprecation', function () {
    allowClasses(SerializationScope::Block, 'App\\Missing');
    $value = null;

    $deprecations = deprecationsTriggeredBy(function () use (&$value) {
        $value = Serialize::unserializeWithScope(SerializationScope::Block, 'a:1:{i:0;O:11:"App\\Missing":0:{}}');
    });

    expect($deprecations)
        ->toBe([])
        ->and($value[0])
        ->toBeInstanceOf(__PHP_Incomplete_Class::class);
});
