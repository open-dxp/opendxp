<?php

declare(strict_types=1);

/**
 * @return list<string>
 */
function getCodeIdentifiers(string $code): array
{
    $identifiers = array_filter(
        token_get_all($code),
        static fn (array|string $token): bool => is_array($token) && $token[0] === T_STRING,
    );

    return array_values(array_map(static fn (array $token): string => $token[1], $identifiers));
}
