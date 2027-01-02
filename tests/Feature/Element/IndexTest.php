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

namespace OpenDxp\Tests\Feature\Element;

use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

it('keeps its index when an older version is published', function (string $factory) {
    $element = $factory::createOne(['index' => 1]);
    $version = $element->saveVersion();
    $element->saveIndex(5);
    Elements::refresh($element);

    $version
        ->loadData()
        ->save();

    expect(Elements::refresh($element)->getIndex())->toBe(5);
})->with([
    'a document' => [DocumentPageFactory::class],
    'an object' => [TestFieldTypesFactory::class],
]);
