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

use OpenDxp\Bootstrap;
use OpenDxp\Event\SystemEvents;

require $argv[1] . '/vendor/autoload.php';

Bootstrap::startupCli()->getContainer()->get('event_dispatcher')->addListener(
    SystemEvents::SHUTDOWN,
    static fn () => throw new RuntimeException('The shutdown listener failed.'),
);

echo 'done';
