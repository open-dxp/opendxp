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

namespace OpenDxp\Tests\Feature\ClassDefinition;

use Exception;
use OpenDxp\Model\DataObject\SelectOptions\Config;
use OpenDxp\Model\DataObject\SelectOptions\Data\SelectOption;
use OpenDxp\Model\Tool\SettingsStore;

it('stores no select options whose enum cannot be built', function () {
    $config = (new Config())
        ->setId('ProbeColors')
        ->setImplementsInterfaces('NoSuchInterface')
        ->setSelectOptions(new SelectOption('red', 'Red'));

    expect(fn () => $config->save())->toThrow(Exception::class)
        ->and(SettingsStore::get('ProbeColors', 'opendxp_select_options'))->toBeNull();
});
