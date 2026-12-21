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

namespace OpenDxp\Tests\Unit\CoreBundle\Command\Bundle;

use OpenDxp\Bundle\CoreBundle\Command\Bundle\Helper\PostStateChange;
use OpenDxp\Bundle\CoreBundle\Command\Bundle\InstallCommand;
use OpenDxp\Cache\Symfony\CacheClearer;
use OpenDxp\Tests\Application\Extension\MockBundleManager;
use OpenDxp\Tests\Fixtures\Bundle\OpenDxpBundle;
use OpenDxp\Tool\AssetsInstaller;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;

it('warns about a bundle without an installer and succeeds', function () {
    $bundleManager = new MockBundleManager([OpenDxpBundle::class => new OpenDxpBundle()]);
    $postStateChange = new PostStateChange(
        new CacheClearer(),
        new AssetsInstaller(),
        new EventDispatcher()
    );
    $tester = new CommandTester(new InstallCommand(
        $bundleManager,
        $postStateChange
    ));

    $tester->execute(['bundle' => OpenDxpBundle::class]);

    expect($tester->getStatusCode())
        ->toBe(Command::SUCCESS)
        ->and($tester->getDisplay())
        ->toContain('has no installer')
        ->and($tester->getDisplay())
        ->not->toContain('already installed');
});
