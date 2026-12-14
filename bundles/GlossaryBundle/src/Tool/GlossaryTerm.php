<?php

declare(strict_types=1);

namespace OpenDxp\Bundle\GlossaryBundle\Tool;

/**
 * @internal
 */
final readonly class GlossaryTerm
{
    public function __construct(
        public string $pattern,
        public ?string $link,
        public ?string $abbreviation,
        public ?int $documentId,
    ) {
    }
}
