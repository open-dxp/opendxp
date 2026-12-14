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

namespace OpenDxp\DataObject\BlockDataMarshaller;

use OpenDxp\Marshaller\MarshallerInterface;

/**
 * @internal
 */
class Password implements MarshallerInterface
{
    public function marshal(mixed $value, array $params = []): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        return $params['fieldDefinition']->toHash($value);
    }

    public function unmarshal(mixed $value, array $params = []): mixed
    {
        return $value;
    }
}
