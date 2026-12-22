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

namespace OpenDxp\Tests\Unit\InstallBundle\BundleConfig;

use OpenDxp\Bundle\InstallBundle\BundleConfig\BundleReader;
use OpenDxp\Bundle\InstallBundle\BundleConfig\BundleWriter;
use OpenDxp\Bundle\SeoBundle\OpenDxpSeoBundle;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Acme\ExampleBundle as AcmeExampleBundle;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Other\ExampleBundle as OtherExampleBundle;

beforeEach(function () {
    $this->bundlesPhpFile = tempnam(sys_get_temp_dir(), 'bundles');
    $bundlesPhp = sprintf(
        '<?php return %s;',
        var_export([OpenDxpSeoBundle::class => ['dev' => true]], return: true)
    );
    file_put_contents($this->bundlesPhpFile, $bundlesPhp);

    $this->reader = new BundleReader($this->bundlesPhpFile);
    $this->writer = new BundleWriter($this->reader);
});

afterEach(fn () => unlink($this->bundlesPhpFile));

it('adds the available bundles and keeps the environments of registered bundles', function () {
    $this->writer->addBundlesToConfig(
        [
            AcmeExampleBundle::class,
            OpenDxpSeoBundle::class,
        ],
        [
            AcmeExampleBundle::class,
            OpenDxpSeoBundle::class,
        ]
    );

    expect($this->reader->read())->toBe([
        AcmeExampleBundle::class => ['all' => true],
        OpenDxpSeoBundle::class => ['dev' => true],
    ]);
});

it('leaves out a bundle that is not available', function () {
    $this->writer->addBundlesToConfig(
        [OtherExampleBundle::class],
        [AcmeExampleBundle::class]
    );

    expect($this->reader->getRegisteredBundles())->toBe([OpenDxpSeoBundle::class]);
});
