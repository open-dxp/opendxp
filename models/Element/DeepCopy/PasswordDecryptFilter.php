<?php

declare(strict_types=1);

namespace OpenDxp\Model\Element\DeepCopy;

use DeepCopy\Filter\Filter;
use DeepCopy\Reflection\ReflectionHelper;
use OpenDxp\Model\DataObject\ClassDefinition\Data;
use OpenDxp\Model\DataObject\Localizedfield;

/**
 * Decrypts the passwords in a stored copy of an object when the copy is loaded.
 * The prefix marks an encrypted password, so the filter needs no field definition.
 *
 * @internal
 */
final class PasswordDecryptFilter implements Filter
{
    private readonly Data\Password $passwordDefinition;

    public function __construct()
    {
        $this->passwordDefinition = new Data\Password();
    }

    public function apply($object, $property, $objectCopier): void
    {
        $reflectionProperty = ReflectionHelper::getProperty($object, $property);

        if (!$reflectionProperty->isInitialized($object)) {
            return;
        }

        $value = $reflectionProperty->getValue($object);

        if ($object instanceof Localizedfield) {
            foreach ($value as $language => $fields) {
                foreach ($fields as $name => $data) {
                    $value[$language][$name] = $this->decrypt($data);
                }
            }
        } else {
            $value = $this->decrypt($value);
        }

        $reflectionProperty->setValue($object, $value);
    }

    private function decrypt(mixed $value): mixed
    {
        return is_string($value) ? $this->passwordDefinition->fromVersionValue($value) : $value;
    }
}
