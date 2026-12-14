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
 * @copyright  Copyright (c) Pimcore GmbH (https://pimcore.com)
 * @copyright  Modification Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Model\Element\Data;

use ArrayAccess;
use OpenDxp\Model;

/**
 * @internal
 */
class MarkerHotspotItem implements ArrayAccess
{
    public const array ELEMENT_TYPES = ['object', 'asset', 'document'];

    public string $name = '';

    public string $type = '';

    public mixed $value = null;

    public function __construct(array $data)
    {
        foreach ($data as $key => $value) {
            $setter = 'set' . $key;
            if (method_exists($this, $setter)) {
                $this->$setter($value);
            }
        }
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }

    public function __serialize(): array
    {
        $data = get_object_vars($this);
        $data['value'] = $this->value instanceof Model\Element\ElementInterface ? $this->value->getId() : $this->value;

        return $data;
    }

    /**
     * Creates an item for every data entry of the given hotspots or markers.
     *
     * @param array[] $hotspots
     *
     * @return array[]
     */
    public static function createHotspotItems(array $hotspots): array
    {
        foreach ($hotspots as $index => $hotspot) {
            if (!is_array($hotspot['data'] ?? null)) {
                continue;
            }

            foreach ($hotspot['data'] as $key => $item) {
                if (is_array($item)) {
                    $hotspots[$index]['data'][$key] = new self($item);
                }
            }
        }

        return $hotspots;
    }

    /**
     * Returns the hotspots for storage. The element in every data entry becomes its ID.
     *
     * @param array[]|null $hotspots
     *
     * @return array[]|null
     */
    public static function getHotspotsForResource(?array $hotspots): ?array
    {
        foreach ($hotspots ?? [] as $index => $hotspot) {
            if (!is_array($hotspot['data'] ?? null)) {
                continue;
            }

            foreach ($hotspot['data'] as $key => $item) {
                if (is_array($item) && ($item['value'] ?? null) instanceof Model\Element\ElementInterface) {
                    $hotspots[$index]['data'][$key]['value'] = $item['value']->getId();
                }
            }
        }

        return $hotspots;
    }

    /**
     * @param string $offset
     */
    public function offsetExists($offset): bool
    {
        return property_exists($this, $offset);
    }

    /**
     * @param string $offset
     */
    public function offsetGet($offset): mixed
    {
        if ($this->offsetExists($offset)) {
            $holdsElementId = in_array($this->type, self::ELEMENT_TYPES, true)
                && $this->value
                && is_numeric($this->value);
            if ($offset === 'value' && $holdsElementId) {
                return Model\Element\Service::getElementById($this->type, (int) $this->value);
            }

            return $this->$offset;
        }

        return null;
    }

    /**
     * @param string $offset
     */
    public function offsetSet($offset, mixed $value): void
    {
        if ($this->offsetExists($offset)) {
            if ($value instanceof Model\Element\ElementInterface) {
                $value = $value->getId();
            }

            $this->$offset = $value;
        }
    }

    /**
     * @param string $offset
     */
    public function offsetUnset($offset): void
    {
        if ($this->offsetExists($offset)) {
            $this->$offset = null;
        }
    }
}
