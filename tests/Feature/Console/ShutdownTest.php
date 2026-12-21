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

use Symfony\Component\Process\Process;

it('outputs nothing when the shutdown fails', function () {
    $process = new Process(
        [PHP_BINARY, fixture('Kernel/shutdown.php'), OPENDXP_PROJECT_ROOT],
        env: ['OPENDXP_PROJECT_ROOT' => OPENDXP_PROJECT_ROOT],
    );
    $process->run();

    expect($process->getOutput() . $process->getErrorOutput())->toBe('done')
        ->and($process->getExitCode())->toBe(0);
});
