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

use OpenDxp\Model\Element\Data\MarkerHotspotItem;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Model\Element\Service;

/**
 * @return array{top: int, left: int, data: list<array<string, mixed>|MarkerHotspotItem>}
 */
function markerWith(array|MarkerHotspotItem $item): array
{
    return [
        'top' => 10,
        'left' => 20,
        'data' => [$item],
    ];
}

/**
 * @return array{name: string, type: string, value: ElementInterface}
 */
function itemHolding(ElementInterface $element): array
{
    return [
        'name' => 'element',
        'type' => Service::getElementType($element),
        'value' => $element,
    ];
}
