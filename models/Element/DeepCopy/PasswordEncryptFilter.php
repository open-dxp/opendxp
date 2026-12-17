<?php

declare(strict_types=1);

namespace OpenDxp\Model\Element\DeepCopy;

/**
 * Encrypts the new passwords in a stored copy of an object.
 *
 * @internal
 */
final class PasswordEncryptFilter extends AbstractPasswordFilter
{
    protected function convert(string $value): string
    {
        return $this->passwordDefinition->toVersionValue($value);
    }
}
