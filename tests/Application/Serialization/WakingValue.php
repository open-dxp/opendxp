<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Application\Serialization;

final class WakingValue
{
    public function __construct(public ?object $object = null)
    {
    }

    public function __wakeup(): void
    {
        $this->object?->isUnserialized();
    }
}
