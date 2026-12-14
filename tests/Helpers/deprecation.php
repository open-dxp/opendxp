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

use OpenDxp\Tool\SerializationScope;

/**
 * @return list<string>
 */
function errorsTriggeredBy(Closure $action, int $levels = E_ALL): array
{
    $messages = [];
    set_error_handler(
        static function (int $type, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        },
        $levels,
    );

    try {
        $action();
    } finally {
        restore_error_handler();
    }

    return $messages;
}

/**
 * @return list<string>
 */
function deprecationsTriggeredBy(Closure $action): array
{
    return errorsTriggeredBy($action, E_USER_DEPRECATED);
}

function disallowedClassDeprecation(string $class, SerializationScope $scope): string
{
    return sprintf(
        'Since open-dxp/opendxp 1.5.9: Unserializing "%s" in scope "%s" without allowing it is deprecated '
        . 'and will throw an exception in 2.0. Add it to "opendxp.serialization.%s.allowed_classes".',
        $class,
        $scope->value,
        $scope->value,
    );
}
