<?php

declare(strict_types=1);

namespace OpenDxp\Tool;

use RuntimeException;

final class ClassNotAllowedException extends RuntimeException
{
    /**
     * @param list<string> $classNames
     */
    public static function fromClassNames(SerializationScope $scope, array $classNames): self
    {
        return new self(sprintf(
            'Unserializing "%s" in scope "%s" is not allowed.'
            . ' Configure the allowed classes in "opendxp.serialization.%s.allowed_classes".',
            implode('", "', $classNames),
            $scope->value,
            $scope->value,
        ));
    }
}
