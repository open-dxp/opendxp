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

namespace OpenDxp\Tests\Unit\Navigation;

use Exception;
use OpenDxp\Navigation\Page;
use SplFileObject;

it('rejects a type that does not extend Page before it constructs the type', function () {
    expect(fn () => Page::factory(['type' => SplFileObject::class]))
        ->toThrow(Exception::class, 'which is not an instance of Page');
});
