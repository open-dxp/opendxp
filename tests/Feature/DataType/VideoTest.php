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

namespace OpenDxp\Tests\Feature\DataType;

use Closure;
use OpenDxp\Model\DataObject\Data\Video;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetVideoFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

it('treats a saved asset video as changed', function (Closure $change) {
    $asset = AssetVideoFactory::createOne();
    $object = TestFieldTypesFactory::createOne(['video' => video($asset)]);
    $definition = $object->getClass()->getFieldDefinition('video');
    $changed = video($asset);
    $change($changed);

    $isEqual = $definition->isEqual($changed, Elements::refresh($object)->getVideo());

    expect($isEqual)->toBeFalse();
})->with([
    'with another title' => [fn (Video $video) => $video->setTitle('other title')],
    'with another poster' => [fn (Video $video) => $video->setPoster(image('other-poster.jpg'))],
]);
