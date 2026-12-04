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
use OpenDxp\Model\DataObject\ClassDefinition\Data\Numeric;
use OpenDxp\Model\DataObject\ClassDefinition\Data\NumericRange;
use OpenDxp\Model\DataObject\ClassDefinition\Data\QuantityValue;

it('rejects decimal scale larger than precision with its own message', function (string $class) {
    $field = new $class();
    $field->setDecimalSize(5);
    $field->setDecimalPrecision(10);

    $field->getColumnType();
})->with([
    Numeric::class,
    NumericRange::class,
    QuantityValue::class,
])->throws(InvalidArgumentException::class, 'Decimal scale can\'t be larger than precision (5)');
