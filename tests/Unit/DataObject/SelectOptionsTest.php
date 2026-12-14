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

namespace OpenDxp\Tests\Unit\DataObject;

use InvalidArgumentException;
use OpenDxp\Model\DataObject\Service;
use SplFileObject;

it('rejects a class that is not a data object class before it constructs the class', function () {
    expect(fn () => Service::getOptionsForSelectField(SplFileObject::class, 'color'))
        ->toThrow(InvalidArgumentException::class, 'is not a data object class');
});
