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

use OpenDxp\Document\Adapter\Ghostscript;
use OpenDxp\Test\Factory\AssetDocumentFactory;

it('counts the pages of a PDF whose filename closes a parenthesis', function () {
    $document = AssetDocumentFactory::createOne([
        'filename' => 'report).pdf',
        'data' => file_get_contents(dirname(__DIR__, 2) . '/Fixtures/cropbox.pdf'),
    ]);

    expect((new Ghostscript())->load($document)->getPageCount())->toBe(1);
});
