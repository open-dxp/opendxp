<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Value;

use Throwable;

/**
 * A process of Concurrency::run() hands this back, because the test can only check what the process returns.
 */
final readonly class TransactionOutcome
{
    /**
     * @param class-string<Throwable>|null $exception
     */
    public function __construct(
        public ?string $exception,
        public int $level,
        public ?int $versionSaves = null,
    ) {
    }
}
