<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Application\Serialization;

use OpenDxp\Test\Serialization\UntrustedObject;

final class TypedValue
{
    public function __construct(public ?UntrustedObject $object = null)
    {
    }
}
