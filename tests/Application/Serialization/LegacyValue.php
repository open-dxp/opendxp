<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Application\Serialization;

use Serializable;

final class LegacyValue implements Serializable
{
    public mixed $value = null;

    public function serialize(): string
    {
        return serialize($this->value);
    }

    public function unserialize(string $data): void
    {
        $this->value = unserialize($data);
    }

    public function __serialize(): array
    {
        return ['value' => $this->value];
    }

    public function __unserialize(array $data): void
    {
        $this->value = $data['value'];
    }
}
