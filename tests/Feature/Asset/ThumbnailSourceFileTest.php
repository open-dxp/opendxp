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

use OpenDxp\Model\Asset\Image;
use OpenDxp\Model\Asset\Image\Thumbnail\Config;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\ThumbnailConfigFactory;
use Symfony\Component\Filesystem\Path;

function writeColouredPng(string $file, int $red, int $alpha): void
{
    $canvas = imagecreatetruecolor(10, 10);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, $red, 0, 0, $alpha));

    imagepng($canvas, $file);
}

function createColouredImage(int $red, int $alpha): Image
{
    $file = tempnam(sys_get_temp_dir(), 'thumbnail-source');
    writeColouredPng($file, $red, $alpha);
    $data = file_get_contents($file);
    unlink($file);

    return AssetImageFactory::createOne([
        'filename' => sprintf('%s.png', uniqid()),
        'data' => $data,
    ]);
}

/**
 * @return array{red: int, alpha: int}
 */
function getThumbnailPixel(Image $image, Config $config): array
{
    $file = $image->getThumbnail($config, deferred: false)->getLocalFile();
    $thumbnail = imagecreatefromstring((string) file_get_contents($file));
    $pixel = imagecolorsforindex($thumbnail, imagecolorat($thumbnail, 5, 5));

    return [
        'red' => $pixel['red'],
        'alpha' => $pixel['alpha'],
    ];
}

beforeEach(function () {
    $this->projectFile = sprintf('%s/var/tmp/%s.png', OPENDXP_PROJECT_ROOT, uniqid());
    $this->webFile = sprintf('%s/var/tmp/%s.png', OPENDXP_WEB_ROOT, uniqid());
    $this->foreignFile = sprintf('/tmp/%s.png', uniqid());
});

afterEach(function () {
    array_map('unlink', array_filter([$this->projectFile, $this->webFile, $this->foreignFile], 'is_file'));
});

it('lays a background image from the web root under the thumbnail', function () {
    writeColouredPng($this->webFile, 255, 0);
    $config = ThumbnailConfigFactory::new()
        ->withBackgroundImage(Path::makeRelative($this->webFile, OPENDXP_WEB_ROOT))
        ->create(['format' => 'PNG']);

    expect(getThumbnailPixel(createColouredImage(0, 127), $config))->toBe([
        'red' => 255,
        'alpha' => 0,
    ]);
});

it('ignores a background image outside the web root', function () {
    writeColouredPng($this->projectFile, 255, 0);
    $config = ThumbnailConfigFactory::new()
        ->withBackgroundImage(Path::makeRelative($this->projectFile, OPENDXP_WEB_ROOT))
        ->create(['format' => 'PNG']);

    expect(getThumbnailPixel(createColouredImage(0, 127), $config))->toBe([
        'red' => 0,
        'alpha' => 127,
    ]);
});

it('ignores a mask outside the project root', function () {
    writeColouredPng($this->foreignFile, 0, 127);
    $config = ThumbnailConfigFactory::new()
        ->withMask(Path::makeRelative($this->foreignFile, OPENDXP_PROJECT_ROOT))
        ->create(['format' => 'PNG']);

    expect(getThumbnailPixel(createColouredImage(255, 0), $config))->toBe([
        'red' => 255,
        'alpha' => 0,
    ]);
});
