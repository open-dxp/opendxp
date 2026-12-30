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

namespace OpenDxp\Tests\Feature\Console;

use OpenDxp;
use OpenDxp\Console\Application;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tool\MaintenanceModeHelperInterface;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\NullOutput;

it('disables the active maintenance mode', function () {
    $maintenanceMode = Container::get(MaintenanceModeHelperInterface::class);
    $maintenanceMode->activate('session-id');

    $application = new Application(OpenDxp::getKernel());
    $application->setAutoExit(false);
    $application->run(new StringInput('opendxp:maintenance-mode --disable'), new NullOutput());

    expect($maintenanceMode->isActive())->toBeFalse();
});
