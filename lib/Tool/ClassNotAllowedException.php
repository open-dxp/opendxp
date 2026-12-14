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

namespace OpenDxp\Tool;

use RuntimeException;

final class ClassNotAllowedException extends RuntimeException
{
    /**
     * @param list<string> $classNames
     */
    public static function fromClassNames(SerializationScope $scope, array $classNames): self
    {
        return new self(sprintf(
            'Unserializing "%s" in scope "%s" is not allowed.'
            . ' Configure the allowed classes in "opendxp.serialization.%s.allowed_classes".',
            implode('", "', $classNames),
            $scope->value,
            $scope->value,
        ));
    }
}
