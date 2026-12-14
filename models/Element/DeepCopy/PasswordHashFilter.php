<?php

declare(strict_types=1);

namespace OpenDxp\Model\Element\DeepCopy;

use DeepCopy\Filter\Filter;
use DeepCopy\Reflection\ReflectionHelper;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\Data;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\DataObject\Data\BlockElement;
use OpenDxp\Model\DataObject\Fieldcollection;
use OpenDxp\Model\DataObject\Localizedfield;
use OpenDxp\Model\DataObject\Objectbrick;

/**
 * Replaces the passwords in a stored copy of an object with their hashes.
 *
 * A password is hashed only on its way into the object tables. A version or a draft stores the object as it is.
 *
 * @internal
 */
final class PasswordHashFilter implements Filter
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
        $hashed = $object instanceof Localizedfield
            ? $this->hashLocalizedPasswords($object, $value)
            : $this->hashPassword($object, $property, $value);

        if ($hashed !== $value) {
            $reflectionProperty->setValue($object, $hashed);
        }
    }

    private function hashPassword(object $object, string $property, mixed $value): mixed
    {
        if (!is_string($value) || empty($value)) {
            return $value;
        }

        $isPassword = $object instanceof BlockElement
            ? $object->getType() === 'password'
            : $this->findFieldDefinition($object, $property) instanceof Data\Password;

        return $isPassword ? $this->passwordDefinition->toHash($value) : $value;
    }

    /**
     * @param array<string, array<string, mixed>> $items
     *
     * @return array<string, array<string, mixed>>
     */
    private function hashLocalizedPasswords(Localizedfield $localizedfield, array $items): array
    {
        $definition = $this->findLocalizedfieldsDefinition($localizedfield);

        foreach ($items as $language => $fields) {
            foreach ($fields as $name => $data) {
                if (
                    is_string($data) &&
                    !empty($data) &&
                    $definition?->getFieldDefinition($name) instanceof Data\Password
                ) {
                    $items[$language][$name] = $this->passwordDefinition->toHash($data);
                }
            }
        }

        return $items;
    }

    private function findFieldDefinition(object $object, string $property): ?Data
    {
        if ($object instanceof Concrete) {
            return ClassDefinition::getById($object->getClassId())?->getFieldDefinition($property);
        }

        if ($object instanceof Objectbrick\Data\AbstractData) {
            return Objectbrick\Definition::getByKey($object->getType())?->getFieldDefinition($property);
        }

        if ($object instanceof Fieldcollection\Data\AbstractData) {
            return Fieldcollection\Definition::getByKey($object->getType())?->getFieldDefinition($property);
        }

        return null;
    }

    private function findLocalizedfieldsDefinition(Localizedfield $localizedfield): ?Data\Localizedfields
    {
        $context = $localizedfield->getContext();
        $containerKey = (string) ($context['containerKey'] ?? '');
        $classId = $localizedfield->getObject()?->getClassId();
        $class = $classId === null ? null : ClassDefinition::getById($classId);

        $container = match ($context['containerType'] ?? null) {
            'fieldcollection' => Fieldcollection\Definition::getByKey($containerKey),
            'objectbrick' => Objectbrick\Definition::getByKey($containerKey),
            'block' => $class?->getFieldDefinition($containerKey),
            default => $class,
        };

        $definition = $container?->getFieldDefinition('localizedfields');

        return $definition instanceof Data\Localizedfields ? $definition : null;
    }
}
