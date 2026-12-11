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
 * @copyright  Copyright (c) Pimcore GmbH (https://pimcore.com)
 * @copyright  Modification Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Tool;

use __PHP_Incomplete_Class;
use OpenDxp;
use OpenDxp\Config;
use ReflectionReference;
use SplObjectStorage;
use Throwable;

final class Serialize
{
    protected static array $loopFilterProcessedObjects = [];

    public static function serialize(mixed $data): string
    {
        return serialize($data);
    }

    /**
     * @param array{allowed_classes?: list<class-string>|bool, max_depth?: int} $options
     */
    public static function unserialize(?string $data = null, array $options = []): mixed
    {
        if (!array_key_exists('allowed_classes', $options)) {
            trigger_deprecation(
                'open-dxp/opendxp',
                '1.5.9',
                'Calling "%s()" without the "allowed_classes" option is deprecated and will allow no classes in 2.0.',
                __METHOD__,
            );
        }

        if (!$data) {
            return $data;
        }

        // PHP warns about a disallowed class only in the legacy C: format. The class becomes a
        // __PHP_Incomplete_Class in both formats.
        if (($options['allowed_classes'] ?? true) === true || !str_contains($data, 'C:')) {
            return unserialize($data, $options);
        }

        $previousHandler = set_error_handler(
            static function (int $type, string $message, string $file, int $line) use (&$previousHandler): bool {
                if ($message === 'Class __PHP_Incomplete_Class has no unserializer') {
                    return true;
                }

                // PHP treats every result of a handler except false as handled.
                return $previousHandler !== null && $previousHandler($type, $message, $file, $line) !== false;
            },
        );

        try {
            return unserialize($data, $options);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Unserializes data into the allowed classes of a scope in opendxp.serialization.
     *
     * A disallowed class in the data has one of three results:
     * - The scopes authentication and tmp_store return null, as if the entry did not exist.
     * - Every other scope throws an exception when opendxp.serialization.strict is on.
     * - Otherwise the scope reports the class as a deprecation and unserializes every class.
     */
    public static function unserializeWithScope(SerializationScope $scope, ?string $data): mixed
    {
        $configuration = Config::getSystemConfiguration('serialization') ?? [];
        $allowedClasses = array_keys(array_filter($configuration[$scope->value]['allowed_classes'] ?? []));

        if (!self::hasSerializedObject($data)) {
            return self::unserialize($data, ['allowed_classes' => $allowedClasses]);
        }

        $error = null;

        try {
            $value = self::unserialize($data, ['allowed_classes' => $allowedClasses]);
        } catch (Throwable $error) {
            // An allowed class can fail on the __PHP_Incomplete_Class of a disallowed class.
            $value = self::unserializeWithoutClasses($data);
        }

        $incompleteClassNames = self::getIncompleteClassNames($value);

        // An allowed class that does not exist also stays a __PHP_Incomplete_Class. It is not disallowed.
        $disallowedClassNames = array_values(array_udiff($incompleteClassNames, $allowedClasses, strcasecmp(...)));

        if ($error !== null && $disallowedClassNames === []) {
            throw $error;
        }

        if ($scope->shouldReturnNullForDisallowedClasses()) {
            return $error === null && $incompleteClassNames === [] ? $value : null;
        }

        if ($disallowedClassNames === []) {
            return $value;
        }

        if ($configuration['strict'] ?? false) {
            throw ClassNotAllowedException::fromClassNames($scope, $disallowedClassNames);
        }

        foreach ($disallowedClassNames as $className) {
            trigger_deprecation(
                'open-dxp/opendxp',
                '1.5.9',
                'Unserializing "%s" in scope "%s" without allowing it is deprecated and will throw an exception in 2.0.'
                . ' Add it to "opendxp.serialization.%s.allowed_classes".',
                $className,
                $scope->value,
                $scope->value,
            );
        }

        return self::unserialize($data, ['allowed_classes' => true]);
    }

    private static function unserializeWithoutClasses(?string $data): mixed
    {
        try {
            return self::unserialize($data, ['allowed_classes' => false]);
        } catch (Throwable) {
            // An error handler from outside can throw for broken data. unserializeWithScope() then throws the first
            // error.
            return null;
        }
    }

    private static function hasSerializedObject(?string $data): bool
    {
        return $data !== null && preg_match('/[OC]:\d+:"/', $data) === 1;
    }

    /**
     * @return list<string>
     */
    private static function getIncompleteClassNames(mixed $value): array
    {
        $classNames = [];
        $visitedReferences = [];
        self::addIncompleteClassNames($value, new SplObjectStorage(), $visitedReferences, $classNames);

        return array_keys($classNames);
    }

    /**
     * @param SplObjectStorage<object, null> $visitedObjects
     * @param array<string, true> $visitedReferences
     * @param array<string, true> $classNames
     */
    private static function addIncompleteClassNames(
        mixed $value,
        SplObjectStorage $visitedObjects,
        array &$visitedReferences,
        array &$classNames,
    ): void {
        if (is_object($value)) {
            if ($visitedObjects->offsetExists($value)) {
                return;
            }

            $visitedObjects->offsetSet($value);
            $isIncomplete = $value instanceof __PHP_Incomplete_Class;

            // (array) also returns private properties of parent classes, unlike get_object_vars().
            $value = (array) $value;

            if ($isIncomplete) {
                // The data can replace the class name with any value. The __PHP_Incomplete_Class still counts.
                $className = $value['__PHP_Incomplete_Class_Name'] ?? null;
                $classNames[is_string($className) ? $className : __PHP_Incomplete_Class::class] = true;
            }
        }

        if (!is_array($value)) {
            return;
        }

        foreach ($value as $key => $item) {
            // An array can contain itself through a reference. Only the reference ID shows that the array was visited.
            $referenceId = ReflectionReference::fromArrayElement($value, $key)?->getId();
            if ($referenceId !== null) {
                if (isset($visitedReferences[$referenceId])) {
                    continue;
                }

                $visitedReferences[$referenceId] = true;
            }

            self::addIncompleteClassNames($item, $visitedObjects, $visitedReferences, $classNames);
        }
    }

    /**
     * @internal
     *
     * Shortcut to access the admin serializer
     */
    public static function getAdminSerializer(): \Symfony\Component\Serializer\Serializer
    {
        return OpenDxp::getContainer()->get('opendxp_admin.serializer');
    }

    /**
     * @internal
     *
     * this is a special json encoder that avoids recursion errors
     * especially for opendxp models that contain massive self referencing objects
     */
    public static function removeReferenceLoops(mixed $data): mixed
    {
        self::$loopFilterProcessedObjects = []; // reset

        return self::loopFilterCycles($data);
    }

    protected static function loopFilterCycles(mixed $element): mixed
    {
        if (is_array($element)) {
            foreach ($element as &$value) {
                $value = self::loopFilterCycles($value);
            }
        } elseif (is_object($element)) {
            try {
                $clone = clone $element; // do not modify the original object
            } catch (Throwable $e) {
                return sprintf('"* NON-CLONEABLE (%s): %s *"', $element::class, $e->getMessage());
            }

            if (in_array($element, self::$loopFilterProcessedObjects, true)) {
                return '"* RECURSION (' . $element::class . ') *"';
            }

            self::$loopFilterProcessedObjects[] = $element;

            $propCollection = get_object_vars($clone);

            foreach ($propCollection as $name => $propValue) {
                if (!str_starts_with($name, "\0")) {
                    $clone->$name = self::loopFilterCycles($propValue);
                }
            }

            array_splice(self::$loopFilterProcessedObjects, array_search($element, self::$loopFilterProcessedObjects, true), 1);

            return $clone;
        }

        return $element;
    }
}
