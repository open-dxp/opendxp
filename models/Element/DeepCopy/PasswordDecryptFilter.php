<?php

declare(strict_types=1);

namespace OpenDxp\Model\Element\DeepCopy;

/**
 * Decrypts the passwords in a stored copy of an object when the copy is loaded.
 *
 * @internal
 */
final class PasswordDecryptFilter extends AbstractPasswordFilter
{
    protected function convert(string $value): string
    {
        return $this->passwordDefinition->fromVersionValue($value);
    }
}
