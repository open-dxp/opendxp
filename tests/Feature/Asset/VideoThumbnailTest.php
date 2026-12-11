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

use OpenDxp\Db;
use OpenDxp\Model\Asset\Video\Thumbnail\Processor;
use OpenDxp\Tool\Serialize;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetVideoFactory;
use OpenDxp\Test\Factory\VideoThumbnailConfigFactory;

it('converts a video to the formats of its thumbnail', function () {
    $config = VideoThumbnailConfigFactory::new()
        ->scalingByWidth(120)
        ->create();
    $video = AssetVideoFactory::new()
        ->convertedTo($config->getName())
        ->create();

    $thumbnail = $video->getThumbnail($config->getName());

    expect($thumbnail)
        ->toHaveKey('status', 'finished')
        ->and($thumbnail['formats'])
        ->toHaveKey('mp4');
});

it('keeps the new filename of a video renamed during conversion', function () {
    $config = VideoThumbnailConfigFactory::new()
        ->scalingByWidth(120)
        ->create();
    $video = AssetVideoFactory::createOne();

    $video->getThumbnail($config->getName());
    $processId = $video->getCustomSetting('thumbnails')[$config->getName()]['processId'];
    Db::get()->update('assets', ['filename' => 'renamed.mp4'], ['id' => $video->getId()]);

    Processor::execute($processId);

    expect(Elements::refresh($video)->getFilename())->toBe('renamed.mp4');
});

it('keeps no state of a conversion replaced by a new upload', function () {
    $config = VideoThumbnailConfigFactory::new()
        ->scalingByWidth(120)
        ->create();
    $video = AssetVideoFactory::createOne();

    $video->getThumbnail($config->getName());
    $processId = $video->getCustomSetting('thumbnails')[$config->getName()]['processId'];
    Db::get()->update('assets', ['customSettings' => Serialize::serialize([])], ['id' => $video->getId()]);

    Processor::execute($processId);

    expect(Elements::refresh($video)->getCustomSetting('thumbnails'))->toBeNull();
});
