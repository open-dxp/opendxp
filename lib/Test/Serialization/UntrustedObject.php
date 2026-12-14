<?php

declare(strict_types=1);

namespace OpenDxp\Test\Serialization;

final class UntrustedObject
{
    private static bool $unserialized = false;

    public function __wakeup(): void
    {
        self::$unserialized = true;
    }

    public static function isUnserialized(): bool
    {
        return self::$unserialized;
    }

    public static function clear(): void
    {
        self::$unserialized = false;
    }
}
