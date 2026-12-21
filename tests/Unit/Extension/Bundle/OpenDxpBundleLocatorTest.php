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

namespace OpenDxp\Tests\Unit\Extension\Bundle;

use OpenDxp\Extension\Bundle\OpenDxpBundleLocator;
use OpenDxp\Tests\Application\Composer\MockPackageInfo;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Acme\ExampleBundle as AcmeExampleBundle;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Other\ExampleBundle as OtherExampleBundle;
use OpenDxp\Tests\Fixtures\Bundle\OpenDxpBundle;
use stdClass;

beforeEach(fn () => $this->packageInfo = new MockPackageInfo([
    [
        'name' => 'acme/example-bundle',
        'type' => 'opendxp-bundle',
        'extra' => [
            'opendxp' => [
                'bundles' => [
                    OtherExampleBundle::class,
                    AcmeExampleBundle::class,
                    stdClass::class,
                    'Acme\MissingBundle',
                ],
            ],
        ],
    ],
    [
        'name' => 'acme/undeclared-bundle',
        'type' => 'opendxp-bundle',
    ],
    [
        'name' => 'acme/library',
        'type' => 'library',
        'extra' => ['opendxp' => ['bundles' => [OpenDxpBundle::class]]],
    ],
]));

it('finds only the bundles that opendxp-bundle packages declare', function () {
    $locator = new OpenDxpBundleLocator($this->packageInfo);

    expect($locator->findDeclaredComposerBundles())->toBe([
        AcmeExampleBundle::class,
        OtherExampleBundle::class,
    ]);
});

it('finds the declared bundles when no search path exists', function () {
    $locator = new OpenDxpBundleLocator($this->packageInfo);

    expect($locator->findBundles())->toBe([
        AcmeExampleBundle::class,
        OtherExampleBundle::class,
    ]);
});
