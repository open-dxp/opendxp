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
use OpenDxp\Bundle\InstallBundle\BundleConfig\BundleReader;
use OpenDxp\Bundle\InstallBundle\Command\InstallCommand;
use OpenDxp\Bundle\InstallBundle\Event\BundleSetupEvent;
use OpenDxp\Bundle\InstallBundle\Event\InstallEvents;
use OpenDxp\Bundle\InstallBundle\Installer;
use OpenDxp\Bundle\SeoBundle\OpenDxpSeoBundle;
use OpenDxp\Bundle\SimpleBackendSearchBundle\OpenDxpSimpleBackendSearchBundle;
use OpenDxp\Bundle\UuidBundle\OpenDxpUuidBundle;
use OpenDxp\Bundle\XliffBundle\OpenDxpXliffBundle;
use OpenDxp\Extension\Bundle\OpenDxpBundleLocator;
use OpenDxp\Tests\Application\Composer\MockPackageInfo;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Acme\ExampleBundle as AcmeExampleBundle;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Other\ExampleBundle as OtherExampleBundle;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;

beforeEach(function () {
    $packageInfo = new MockPackageInfo([
        [
            'name' => 'acme/bundles',
            'type' => 'opendxp-bundle',
            'extra' => [
                'opendxp' => [
                    'bundles' => [
                        AcmeExampleBundle::class,
                        OtherExampleBundle::class,
                        OpenDxpGlossaryBundle::class,
                    ],
                ],
            ],
        ],
    ]);

    $this->bundlesPhpFile = tempnam(sys_get_temp_dir(), 'bundles');
    $this->eventDispatcher = new EventDispatcher();
    $this->installer = new Installer(
        new NullLogger(),
        $this->eventDispatcher,
        new OpenDxpBundleLocator($packageInfo)
    );
    $this->tester = new CommandTester(new InstallCommand(
        $this->installer,
        new EventDispatcher(),
        new BundleReader($this->bundlesPhpFile)
    ));
});

afterEach(function () {
    putenv('OPENDXP_INSTALL_INSTALL_BUNDLES');
    putenv('OPENDXP_INSTALL_WITH_INSTALLABLE_BUNDLES');
    putenv('OPENDXP_INSTALL_WITH_COMPOSER_BUNDLES');

    unlink($this->bundlesPhpFile);
});

/**
 * @param list<class-string> $bundles
 */
function registerBundles(string $bundlesPhpFile, array $bundles): void
{
    $bundleConfigs = array_fill_keys(
        $bundles,
        ['all' => true]
    );
    $bundlesPhp = sprintf(
        '<?php return %s;',
        var_export($bundleConfigs, return: true)
    );

    file_put_contents($bundlesPhpFile, $bundlesPhp);
}

function listenToBundleSetup(EventDispatcher $eventDispatcher, callable $listener): void
{
    $eventDispatcher->addListener(InstallEvents::EVENT_BUNDLE_SETUP, $listener);
}

function requireUuidBundle(EventDispatcher $eventDispatcher): void
{
    listenToBundleSetup(
        $eventDispatcher,
        fn (BundleSetupEvent $event) => $event->addRequiredBundle('OpenDxpUuidBundle', OpenDxpUuidBundle::class)
    );
}

function installableChoice(string $bundle): string
{
    return (string) array_search(
        $bundle,
        array_keys(Installer::INSTALLABLE_BUNDLES),
        true
    );
}

/**
 * @param array<string, mixed> $options
 */
function executeWithoutInteraction(CommandTester $tester, array $options = []): void
{
    $tester->execute(
        $options,
        ['interactive' => false]
    );
}

/**
 * @param list<string> $inputs
 * @param array<string, mixed> $options
 */
function executeInteractively(CommandTester $tester, array $inputs, array $options = []): void
{
    $tester->setInputs($inputs);
    $tester->execute([
        '--admin-username' => 'admin',
        '--admin-password' => 'admin',
        '--mysql-username' => 'db',
        '--mysql-password' => 'db',
        '--mysql-database' => 'db',
        ...$options,
    ]);
}

it('installs all installable bundles', function () {
    executeWithoutInteraction(
        $this->tester,
        ['--with-installable-bundles' => true]
    );

    expect($this->installer->getBundlesToInstall())->toBe(array_values(Installer::INSTALLABLE_BUNDLES));
});

it('installs all composer bundles, but no installable bundle among them', function () {
    executeWithoutInteraction(
        $this->tester,
        ['--with-composer-bundles' => true]
    );

    expect($this->installer->getBundlesToInstall())->toBe([
        AcmeExampleBundle::class,
        OtherExampleBundle::class,
    ]);
});

it('combines the bundle options', function () {
    executeWithoutInteraction(
        $this->tester,
        [
            '--with-composer-bundles' => true,
            '--install-bundles' => sprintf('OpenDxpUuidBundle, %s', AcmeExampleBundle::class),
        ]
    );

    expect($this->installer->getBundlesToInstall())->toBe([
        AcmeExampleBundle::class,
        OtherExampleBundle::class,
        OpenDxpUuidBundle::class,
    ]);
});

it('installs a bundle listed by its class', function () {
    executeWithoutInteraction(
        $this->tester,
        ['--install-bundles' => OpenDxpUuidBundle::class]
    );

    expect($this->installer->getBundlesToInstall())->toBe([OpenDxpUuidBundle::class]);
});

it('installs the required bundles with a bundle option', function () {
    requireUuidBundle($this->eventDispatcher);

    executeWithoutInteraction(
        $this->tester,
        ['--with-composer-bundles' => true]
    );

    expect($this->installer->getBundlesToInstall())->toBe([
        OpenDxpUuidBundle::class,
        AcmeExampleBundle::class,
        OtherExampleBundle::class,
    ]);
});

it('installs only the required bundles with a bundle list option without a list', function () {
    requireUuidBundle($this->eventDispatcher);

    executeWithoutInteraction(
        $this->tester,
        ['--install-bundles' => null]
    );

    expect($this->installer->getBundlesToInstall())->toBe([OpenDxpUuidBundle::class]);
});

it('asks for no bundles with a bundle list option without a list', function () {
    requireUuidBundle($this->eventDispatcher);

    executeInteractively(
        $this->tester,
        ['no'],
        ['--install-bundles' => null]
    );

    expect($this->installer->getBundlesToInstall())
        ->toBe([OpenDxpUuidBundle::class])
        ->and($this->tester->getDisplay())
        ->not->toContain('Do you want to install');
});

it('reads the bundle options from env vars', function () {
    putenv('OPENDXP_INSTALL_WITH_COMPOSER_BUNDLES=1');
    putenv('OPENDXP_INSTALL_INSTALL_BUNDLES=OpenDxpUuidBundle');

    executeWithoutInteraction($this->tester);

    expect($this->installer->getBundlesToInstall())->toBe([
        AcmeExampleBundle::class,
        OtherExampleBundle::class,
        OpenDxpUuidBundle::class,
    ]);
});

it('ignores a bundle flag that an env var switches off', function (string $value) {
    putenv(sprintf('OPENDXP_INSTALL_WITH_INSTALLABLE_BUNDLES=%s', $value));

    executeWithoutInteraction($this->tester);

    expect($this->installer->getBundlesToInstall())->toBe([]);
})->with([
    'false' => ['false'],
    'no' => ['no'],
    'off' => ['off'],
]);

it('warns about unknown bundles and leaves them out', function () {
    executeWithoutInteraction(
        $this->tester,
        ['--install-bundles' => 'OpenDxpUuidBundle,UnknownBundle']
    );

    expect($this->installer->getBundlesToInstall())
        ->toBe([OpenDxpUuidBundle::class])
        ->and($this->tester->getDisplay())
        ->toContain('Ignoring unknown bundles: UnknownBundle');
});

it('treats a short name that several composer bundles share as unknown', function () {
    executeWithoutInteraction(
        $this->tester,
        ['--install-bundles' => 'ExampleBundle']
    );

    expect($this->installer->getBundlesToInstall())
        ->toBe([])
        ->and($this->tester->getDisplay())
        ->toContain('Ignoring unknown bundles: ExampleBundle');
});

it('selects no bundles without a bundle option', function () {
    executeWithoutInteraction($this->tester);

    expect($this->installer->getBundlesToInstall())->toBe([]);
});

it('dispatches the bundle setup event once without interaction', function () {
    $dispatched = 0;
    listenToBundleSetup(
        $this->eventDispatcher,
        function () use (&$dispatched) {
            $dispatched++;
        }
    );

    executeWithoutInteraction(
        $this->tester,
        ['--install-bundles' => 'OpenDxpUuidBundle']
    );

    expect($dispatched)->toBe(1);
});

it('dispatches the bundle setup event once in interactive mode', function () {
    $dispatched = 0;
    listenToBundleSetup(
        $this->eventDispatcher,
        function () use (&$dispatched) {
            $dispatched++;
        }
    );

    executeInteractively(
        $this->tester,
        [
            'no',
            'no',
            'no',
        ]
    );

    expect($dispatched)->toBe(1);
});

it('asks only for the composer bundles with all installable bundles', function () {
    executeInteractively(
        $this->tester,
        [
            'yes',
            '0',
            'no',
        ],
        ['--with-installable-bundles' => true]
    );

    expect($this->installer->getBundlesToInstall())
        ->toBe([
            ...array_values(Installer::INSTALLABLE_BUNDLES),
            AcmeExampleBundle::class,
        ])
        ->and($this->tester->getDisplay())
        ->not->toContain('install installable bundles');
});

it('asks only for the installable bundles with all composer bundles', function () {
    executeInteractively(
        $this->tester,
        [
            'yes',
            installableChoice('OpenDxpSimpleBackendSearchBundle'),
            'no',
        ],
        ['--with-composer-bundles' => true]
    );

    expect($this->installer->getBundlesToInstall())
        ->toBe([
            OpenDxpSimpleBackendSearchBundle::class,
            AcmeExampleBundle::class,
            OtherExampleBundle::class,
        ])
        ->and($this->tester->getDisplay())
        ->not->toContain('install composer bundles');
});

it('asks for no bundles with both bundle flags', function () {
    executeInteractively(
        $this->tester,
        ['no'],
        [
            '--with-installable-bundles' => true,
            '--with-composer-bundles' => true,
        ]
    );

    expect($this->installer->getBundlesToInstall())
        ->toBe([
            ...array_values(Installer::INSTALLABLE_BUNDLES),
            AcmeExampleBundle::class,
            OtherExampleBundle::class,
        ])
        ->and($this->tester->getDisplay())
        ->not->toContain('Do you want to install');
});

it('asks for no bundles with a bundle list', function () {
    executeInteractively(
        $this->tester,
        ['no'],
        ['--install-bundles' => 'OpenDxpUuidBundle']
    );

    expect($this->installer->getBundlesToInstall())
        ->toBe([OpenDxpUuidBundle::class])
        ->and($this->tester->getDisplay())
        ->not->toContain('Do you want to install');
});

it('asks for no bundles when a subscriber clears the bundle lists', function () {
    listenToBundleSetup(
        $this->eventDispatcher,
        fn (BundleSetupEvent $event) => $event->clearBundlesAndRecommendations()
    );

    executeInteractively(
        $this->tester,
        ['no']
    );

    expect($this->tester->getDisplay())->not->toContain('Do you want to install');
});

it('asks for the installable and the composer bundles one after the other', function () {
    executeInteractively(
        $this->tester,
        [
            'yes',
            installableChoice('OpenDxpSimpleBackendSearchBundle'),
            'yes',
            '0',
            'no',
        ]
    );

    expect($this->installer->getBundlesToInstall())->toBe([
        OpenDxpSimpleBackendSearchBundle::class,
        AcmeExampleBundle::class,
    ]);
});

it('adds the required bundles to the bundles the user selects', function () {
    requireUuidBundle($this->eventDispatcher);

    executeInteractively(
        $this->tester,
        [
            'yes',
            installableChoice('OpenDxpSimpleBackendSearchBundle'),
            'no',
            'no',
        ]
    );

    expect($this->installer->getBundlesToInstall())->toBe([
        OpenDxpUuidBundle::class,
        OpenDxpSimpleBackendSearchBundle::class,
    ]);
});

it('installs no required bundle when the user declines every bundle question', function () {
    requireUuidBundle($this->eventDispatcher);

    executeInteractively(
        $this->tester,
        [
            'no',
            'no',
            'no',
        ]
    );

    expect($this->installer->getBundlesToInstall())->toBe([]);
});

it('preselects the installable bundles that bundles.php registers and installs them on enter', function () {
    registerBundles(
        $this->bundlesPhpFile,
        [
            OpenDxpGlossaryBundle::class,
            OpenDxpSeoBundle::class,
        ]
    );

    executeInteractively(
        $this->tester,
        [
            '',
            '',
            'no',
            'no',
        ]
    );

    expect($this->installer->getBundlesToInstall())->toBe([
        OpenDxpGlossaryBundle::class,
        OpenDxpSeoBundle::class,
    ]);
});

it('preselects the composer bundles that bundles.php registers', function () {
    registerBundles(
        $this->bundlesPhpFile,
        [AcmeExampleBundle::class]
    );

    executeInteractively(
        $this->tester,
        [
            'no',
            '',
            '',
            'no',
        ]
    );

    expect($this->installer->getBundlesToInstall())->toBe([AcmeExampleBundle::class]);
});

it('preselects the bundles a subscriber recommends by key or by class in both lists', function () {
    listenToBundleSetup(
        $this->eventDispatcher,
        function (BundleSetupEvent $event) {
            $event->addRecommendedBundle(OpenDxpXliffBundle::class);
            $event->addRecommendedBundle(AcmeExampleBundle::class);
            $event->addRecommendedBundle('OpenDxpSeoBundle');
        }
    );

    executeInteractively(
        $this->tester,
        [
            '',
            '',
            '',
            '',
            'no',
        ]
    );

    expect($this->installer->getBundlesToInstall())->toBe([
        OpenDxpSeoBundle::class,
        OpenDxpXliffBundle::class,
        AcmeExampleBundle::class,
    ]);
});
