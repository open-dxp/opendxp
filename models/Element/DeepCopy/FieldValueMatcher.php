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

namespace OpenDxp\Model\Element\DeepCopy;

use DeepCopy\Matcher\Matcher;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\DataObject\Data\BlockElement;
use OpenDxp\Model\DataObject\Fieldcollection;
use OpenDxp\Model\DataObject\Localizedfield;
use OpenDxp\Model\DataObject\Objectbrick;

/**
 * @internal
 */
final class FieldValueMatcher implements Matcher
{
    public function matches($object, $property): bool
    {
        return $object instanceof Concrete
            || $object instanceof Objectbrick\Data\AbstractData
            || $object instanceof Fieldcollection\Data\AbstractData
            || ($object instanceof Localizedfield && $property === 'items')
            || ($object instanceof BlockElement && $property === 'data');
    }
}
