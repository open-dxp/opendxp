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

namespace OpenDxp\Tests\Feature\Image;

use OpenDxp\Image\Adapter\Imagick;

function loadSvg(): Imagick
{
    $file = tempnam(sys_get_temp_dir(), 'svg') . '.svg';
    file_put_contents($file, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100"><rect width="200" height="100" fill="#003c64"/></svg>');

    $adapter = new Imagick();
    $adapter->load($file);

    return $adapter;
}

it('resizes an SVG to the requested width', function () {
    $adapter = loadSvg();
    $adapter->scaleByWidth(600);

    expect($adapter->getResource()->getImageWidth())->toBe(600)
        ->and($adapter->getResource()->getNumberImages())->toBe(1);
});

it('crops an SVG that is smaller than the cover box', function () {
    $adapter = loadSvg();
    $adapter->cover(400, 400);

    expect([$adapter->getResource()->getImageWidth(), $adapter->getResource()->getImageHeight()])->toBe([400, 400]);
});
