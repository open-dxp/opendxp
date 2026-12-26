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

namespace OpenDxp\Tests\Support;

use OpenDxp\Db;
use OpenDxp\Model\DataObject\ClassDefinition\Data\CustomResourcePersistingInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Input;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\DataObject\Fieldcollection\Data\AbstractData as FieldcollectionData;
use OpenDxp\Model\DataObject\Localizedfield;
use OpenDxp\Model\DataObject\Objectbrick\Data\AbstractData as ObjectbrickData;

/**
 * A field type that stores its data in a table of its own, which does not exist.
 */
class MissingTableInput extends Input implements CustomResourcePersistingInterface
{
    public const string TABLE = 'missing_table_input';

    public function save(Localizedfield|FieldcollectionData|ObjectbrickData|Concrete $object, array $params = []): void
    {
        Db::get()->insert(self::TABLE, ['id' => 1]);
    }

    public function load(Localizedfield|FieldcollectionData|ObjectbrickData|Concrete $object, array $params = []): mixed
    {
        return null;
    }

    public function delete(Localizedfield|FieldcollectionData|ObjectbrickData|Concrete $object, array $params = []): void
    {
    }
}
