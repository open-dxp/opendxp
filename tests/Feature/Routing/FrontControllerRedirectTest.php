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

namespace OpenDxp\Tests\Feature\Routing;

it('redirects a path behind the front controller to the same host', function (string $path) {
    expect(answerTo($path)->headers->get('Location'))->toBe('/evil.test');
})->with([
    'a backslash' => ['/app.php/%5Cevil.test'],
    'a tab before a backslash' => ['/app.php/%09%5Cevil.test'],
]);
