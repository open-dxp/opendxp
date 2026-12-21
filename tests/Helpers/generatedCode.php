<?php

declare(strict_types=1);

/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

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
