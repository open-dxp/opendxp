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

namespace OpenDxp\Tests\Feature\Asset;

use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Serialization\UntrustedObject;
use OpenDxp\Test\Settings;
use OpenDxp\Tool\ClassNotAllowedException;
use stdClass;

afterEach(fn () => UntrustedObject::clear());

it('rejects a disallowed class in custom settings in strict mode', function () {
    $asset = AssetImageFactory::createOne();
    $asset->setCustomSetting('untrusted', new UntrustedObject());
    $asset->save();

    Settings::override(['serialization' => ['strict' => true]]);

    expect(fn () => Elements::refresh($asset)->getCustomSettings())
        ->toThrow(ClassNotAllowedException::class)
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
});

it('loads a plain object in custom settings without a deprecation', function () {
    $asset = AssetImageFactory::createOne();
    $asset->setCustomSetting('plain', new stdClass());
    $asset->save();
    $loaded = null;

    $deprecations = deprecationsTriggeredBy(function () use ($asset, &$loaded) {
        $loaded = Elements::refresh($asset)->getCustomSetting('plain');
    });

    expect($deprecations)
        ->toBe([])
        ->and($loaded)
        ->toBeInstanceOf(stdClass::class);
});
