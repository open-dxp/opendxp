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
 * @internal
 */
abstract class AbstractPasswordFilter implements Filter
{
    protected readonly Data\Password $passwordDefinition;

    public function __construct()
    {
        $this->passwordDefinition = new Data\Password();
    }

    abstract protected function convert(string $value): string;

    public function apply($object, $property, $objectCopier): void
    {
        $reflectionProperty = ReflectionHelper::getProperty($object, $property);

        if (!$reflectionProperty->isInitialized($object)) {
            return;
        }

        $value = $reflectionProperty->getValue($object);

        $reflectionProperty->setValue(
            $object,
            $object instanceof Localizedfield
                ? $this->convertLocalizedPasswords($object, $value)
                : $this->convertPassword($object, $property, $value),
        );
    }

    private function convertPassword(object $object, string $property, mixed $value): mixed
    {
        if (!is_string($value) || empty($value)) {
            return $value;
        }

        $isPassword = $object instanceof BlockElement
            ? $object->getType() === 'password'
            : $this->findFieldDefinition($object, $property) instanceof Data\Password;

        return $isPassword ? $this->convert($value) : $value;
    }

    /**
     * @param array<string, array<string, mixed>> $items
     *
     * @return array<string, array<string, mixed>>
     */
    private function convertLocalizedPasswords(Localizedfield $localizedfield, array $items): array
    {
        $definition = $this->findLocalizedfieldsDefinition($localizedfield);

        foreach ($items as $language => $fields) {
            foreach ($fields as $name => $data) {
                if (
                    is_string($data) &&
                    !empty($data) &&
                    $definition?->getFieldDefinition($name) instanceof Data\Password
                ) {
                    $items[$language][$name] = $this->convert($data);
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
        // A loaded copy has no object yet. A block keeps the class in its context.
        $classId = $localizedfield->getObject()?->getClassId() ?? $context['classId'] ?? null;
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
