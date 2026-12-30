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

namespace OpenDxp\Tests\Feature\Maintenance;

use OpenDxp;
use OpenDxp\Cache\Symfony\CacheClearer;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tool\MaintenanceModeHelperInterface;

it('warms up the Symfony cache in maintenance mode', function () {
    Container::get(MaintenanceModeHelperInterface::class)->activate('session-id');

    $process = (new CacheClearer())->warmup(OpenDxp::getKernel()->getEnvironment(), [
        'no-optional-warmers' => true,
    ]);

    expect($process->isSuccessful())->toBeTrue();
});
