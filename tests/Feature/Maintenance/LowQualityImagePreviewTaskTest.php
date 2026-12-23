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

namespace OpenDxp\Tests\Feature\Maintenance;

use OpenDxp\Maintenance\Tasks\LowQualityImagePreviewTask;
use OpenDxp\Model\Asset;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tool\Storage;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Lock\LockFactory;

function lowQualityImagePreviewTask(): LowQualityImagePreviewTask
{
    return new LowQualityImagePreviewTask(new NullLogger(), Container::get(LockFactory::class));
}

function imageWithoutLowQualityPreview(): Asset\Image
{
    $image = AssetImageFactory::createOne();
    // Thumbnails live outside the transaction. A run with the same faker seed finds the files of the last one.
    $image->clearThumbnails(force: true);

    return $image;
}

// Reads the storage instead of getLowQualityPreviewDataUri(), which warns about a missing file.
function hasLowQualityPreview(Asset\Image $image): bool
{
    return Storage::get('thumbnail')->fileExists(sprintf(
        '%s/%d/image-thumb__%d__-low-quality-preview.svg',
        rtrim($image->getRealPath(), '/'),
        $image->getId(),
        $image->getId(),
    ));
}

beforeEach(function () {
    Clock::set(new MockClock('2026-01-01 02:00:00'));
});

afterEach(function () {
    Clock::set(new NativeClock());
});

it('generates the low quality preview of an image at night', function () {
    $image = imageWithoutLowQualityPreview();

    lowQualityImagePreviewTask()->execute();

    expect(hasLowQualityPreview($image))->toBeTrue();
});

// A messenger consumer keeps one task for its whole life and executes it on every maintenance run.
it('runs once in 48 hours when the same task is executed again', function () {
    $task = lowQualityImagePreviewTask();
    $task->execute();
    $image = imageWithoutLowQualityPreview();

    $task->execute();

    expect(hasLowQualityPreview($image))->toBeFalse();
});
