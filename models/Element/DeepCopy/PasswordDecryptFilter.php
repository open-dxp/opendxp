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

namespace OpenDxp\Model\Element\DeepCopy;

/**
 * Decrypts the passwords in a stored copy of an object when the copy is loaded.
 *
 * @internal
 */
final class PasswordDecryptFilter extends AbstractPasswordFilter
{
    protected function convert(string $value): string
    {
        return $this->passwordDefinition->fromVersionValue($value);
    }
}
