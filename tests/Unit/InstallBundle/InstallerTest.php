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

namespace OpenDxp\Tests\Unit\InstallBundle;

use OpenDxp\Bundle\GlossaryBundle\OpenDxpGlossaryBundle;
use OpenDxp\Bundle\InstallBundle\Installer;
use OpenDxp\Extension\Bundle\OpenDxpBundleLocator;
use OpenDxp\Tests\Application\Composer\MockPackageInfo;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Acme\ExampleBundle as AcmeExampleBundle;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;

beforeEach(function () {
    $packageInfo = new MockPackageInfo([
        [
            'name' => 'acme/bundles',
            'type' => 'opendxp-bundle',
            'extra' => [
                'opendxp' => [
                    'bundles' => [
                        OpenDxpGlossaryBundle::class,
                        AcmeExampleBundle::class,
                    ],
                ],
            ],
        ],
    ]);

    $this->installer = new Installer(
        new NullLogger(),
        new EventDispatcher(),
        new OpenDxpBundleLocator($packageInfo)
    );
});

it('offers the declared composer bundles that are not installable', function () {
    expect($this->installer->dispatchBundleSetupEvent()->getComposerBundles())->toBe([
        'ExampleBundle' => AcmeExampleBundle::class,
    ]);
});

it('installs only the bundles it knows', function () {
    $availableBundles = $this->installer->dispatchBundleSetupEvent()->getAvailableBundles();

    $this->installer->setBundlesToInstall(
        [
            'ExampleBundle',
            'UnknownBundle',
        ],
        $availableBundles
    );

    expect($this->installer->getBundlesToInstall())->toBe([AcmeExampleBundle::class]);
});
