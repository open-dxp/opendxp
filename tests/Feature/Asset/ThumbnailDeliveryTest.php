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

use League\Flysystem\StorageAttributes;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\ThumbnailConfigFactory;
use OpenDxp\Tool\Storage;

beforeEach(function () {
    $this->image = AssetImageFactory::createOne();
    $this->config = ThumbnailConfigFactory::new()
        ->scalingByWidth(5)
        ->create(['format' => 'PNG']);
    $this->folder = sprintf(
        '%d/image-thumb__%d__%s',
        $this->image->getId(),
        $this->image->getId(),
        $this->config->getName(),
    );
});

afterEach(function () {
    Storage::get('thumbnail')->deleteDirectory($this->folder);
});

it('writes no thumbnail file under an extension that is not an image format', function () {
    answerTo(sprintf(
        '%simage-thumb__%d__%s/thumbnail.php',
        $this->image->getPath(),
        $this->image->getId(),
        $this->config->getName(),
    ));

    $extensions = Storage::get('thumbnail')
        ->listContents($this->folder)
        ->map(fn (StorageAttributes $file) => pathinfo($file->path(), PATHINFO_EXTENSION))
        ->toArray();

    expect($extensions)->toBe(['png']);
});

it('serves a thumbnail under the extension of another image format', function () {
    $response = answerTo(sprintf(
        '%simage-thumb__%d__%s/thumbnail.jpg',
        $this->image->getPath(),
        $this->image->getId(),
        $this->config->getName(),
    ));

    expect($response->getStatusCode())->toBe(200);
});
