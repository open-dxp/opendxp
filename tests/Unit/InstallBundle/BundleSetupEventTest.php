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

use OpenDxp\Bundle\InstallBundle\Event\BundleSetupEvent;
use OpenDxp\Bundle\UuidBundle\OpenDxpUuidBundle;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Acme\ExampleBundle as AcmeExampleBundle;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Acme\OpenDxpUuidBundle as AcmeUuidBundle;
use OpenDxp\Tests\Fixtures\Bundle\Composer\Other\ExampleBundle as OtherExampleBundle;

beforeEach(fn () => $this->event = new BundleSetupEvent(
    ['InstallableBundle' => 'App\InstallableBundle'],
    ['InstallableBundle'],
    [
        'App\NewsBundle',
        'App\MembersBundle',
        'App\InstallableBundle',
    ],
));

it('leaves out composer bundles that are installable', function () {
    expect($this->event->getComposerBundles())->toBe([
        'NewsBundle' => 'App\NewsBundle',
        'MembersBundle' => 'App\MembersBundle',
    ]);
});

it('leaves out composer bundles that are required', function () {
    $this->event->addRequiredBundle('Members', 'App\MembersBundle');

    expect($this->event->getComposerBundles())->toBe(['NewsBundle' => 'App\NewsBundle']);
});

it('leaves out composer bundles that a subscriber adds as installable', function () {
    $this->event->addInstallableBundle('News', 'App\NewsBundle');

    expect($this->event->getComposerBundles())->toBe(['MembersBundle' => 'App\MembersBundle']);
});

it('keys every composer bundle by its class when several share a short name', function () {
    $event = new BundleSetupEvent(
        [],
        [],
        [
            AcmeExampleBundle::class,
            OtherExampleBundle::class,
        ]
    );

    expect($event->getComposerBundles())->toBe([
        AcmeExampleBundle::class => AcmeExampleBundle::class,
        OtherExampleBundle::class => OtherExampleBundle::class,
    ]);
});

it('keys a composer bundle by its class when an installable bundle has its key', function () {
    $event = new BundleSetupEvent(
        ['OpenDxpUuidBundle' => OpenDxpUuidBundle::class],
        [],
        [AcmeUuidBundle::class]
    );

    expect($event->getComposerBundles())->toBe([
        AcmeUuidBundle::class => AcmeUuidBundle::class,
    ]);
});

it('keys a composer bundle by its class when a required bundle has its key', function () {
    $this->event->addRequiredBundle('MembersBundle', 'App\OtherMembersBundle');

    expect($this->event->getAvailableBundles())->toBe([
        'MembersBundle' => 'App\OtherMembersBundle',
        'InstallableBundle' => 'App\InstallableBundle',
        'NewsBundle' => 'App\NewsBundle',
        'App\MembersBundle' => 'App\MembersBundle',
    ]);
});

it('removes a composer bundle by its key', function () {
    $this->event->removeInstallableBundle('NewsBundle');

    expect($this->event->getComposerBundles())->toBe(['MembersBundle' => 'App\MembersBundle']);
});

it('removes a composer bundle by its class', function () {
    $this->event->removeInstallableBundle('App\NewsBundle');

    expect($this->event->getComposerBundles())->toBe(['MembersBundle' => 'App\MembersBundle']);
});

it('removes an installable bundle and its recommendation by its class', function () {
    $this->event->removeInstallableBundle('App\InstallableBundle');

    expect($this->event->getBundles())
        ->toBe([])
        ->and($this->event->getRecommendedBundles())
        ->toBe([]);
});

it('keeps the composer bundle when the installable bundle with its key is removed', function () {
    $this->event->addInstallableBundle('NewsBundle', 'App\OtherNewsBundle');

    $this->event->removeInstallableBundle('NewsBundle');

    expect($this->event->getComposerBundles())->toBe([
        'NewsBundle' => 'App\NewsBundle',
        'MembersBundle' => 'App\MembersBundle',
    ]);
});

it('keeps a removed composer bundle out of both lists after a subscriber made it installable', function () {
    $this->event->addInstallableBundle('NewsBundle', 'App\NewsBundle');

    $this->event->removeInstallableBundle('NewsBundle');

    expect($this->event->getAvailableBundles())->toBe([
        'InstallableBundle' => 'App\InstallableBundle',
        'MembersBundle' => 'App\MembersBundle',
    ]);
});

it('drops the recommendation of a removed bundle', function () {
    $this->event->addRecommendedBundle('App\NewsBundle');

    $this->event->removeInstallableBundle('NewsBundle');

    expect($this->event->getRecommendedBundles())->toBe(['InstallableBundle']);
});

it('clears the composer bundles with the bundles and recommendations', function () {
    $this->event->clearBundlesAndRecommendations();

    expect($this->event->getBundles())
        ->toBe([])
        ->and($this->event->getRecommendedBundles())
        ->toBe([])
        ->and($this->event->getComposerBundles())
        ->toBe([]);
});

it('makes composer bundles available', function () {
    $this->event->addRequiredBundle('RequiredBundle', 'App\RequiredBundle');

    expect($this->event->getAvailableBundles())->toBe([
        'RequiredBundle' => 'App\RequiredBundle',
        'InstallableBundle' => 'App\InstallableBundle',
        'NewsBundle' => 'App\NewsBundle',
        'MembersBundle' => 'App\MembersBundle',
    ]);
});

it('keeps working without composer bundles', function () {
    $event = new BundleSetupEvent(
        ['InstallableBundle' => 'App\InstallableBundle'],
        []
    );

    expect($event->getAvailableBundles())->toBe(['InstallableBundle' => 'App\InstallableBundle']);
});

it('recommends a composer bundle without making it installable', function () {
    $this->event->addRecommendedBundle('NewsBundle');

    expect($this->event->getRecommendedBundles())
        ->toBe([
            'InstallableBundle',
            'NewsBundle',
        ])
        ->and($this->event->getBundles())
        ->toBe(['InstallableBundle' => 'App\InstallableBundle']);
});

it('recommends a bundle only once', function () {
    $this->event->addRecommendedBundle('InstallableBundle');

    expect($this->event->getRecommendedBundles())->toBe(['InstallableBundle']);
});

it('finds the key of an available bundle', function (string $bundle, ?string $key) {
    expect($this->event->findBundleKey($bundle))->toBe($key);
})->with([
    'its key' => ['NewsBundle', 'NewsBundle'],
    'its class' => ['App\NewsBundle', 'NewsBundle'],
    'an unknown name' => ['App\UnknownBundle', null],
]);
