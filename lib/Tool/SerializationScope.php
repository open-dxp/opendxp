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

enum SerializationScope: string
{
    case Authentication = 'authentication';
    case TmpStore = 'tmp_store';
    case Block = 'block';
    case Editable = 'editable';
    case AssetCustomSettings = 'asset_custom_settings';

    public function shouldReturnNullForDisallowedClasses(): bool
    {
        return match ($this) {
            self::Authentication, self::TmpStore => true,
            self::Block, self::Editable, self::AssetCustomSettings => false,
        };
    }
}
