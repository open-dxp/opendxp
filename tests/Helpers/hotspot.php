<?php

declare(strict_types=1);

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
