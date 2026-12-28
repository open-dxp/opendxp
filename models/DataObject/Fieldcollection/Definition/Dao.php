<?php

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

namespace OpenDxp\Model\DataObject\Fieldcollection\Definition;

use OpenDxp\Model;
use OpenDxp\Model\DataObject;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\Fieldcollection\Definition $model
 */
class Dao extends Model\Dao\AbstractDao
{
    use DataObject\ClassDefinition\Helper\Dao;

    protected array $tableDefinitions = [];

    public function getTableName(DataObject\ClassDefinition $class): string
    {
        return 'object_collection_' . $this->model->getKey() . '_' . $class->getId();
    }

    public function getLocalizedTableName(DataObject\ClassDefinition $class): string
    {
        return 'object_collection_' . $this->model->getKey() . '_localized_' . $class->getId();
    }

    public function delete(DataObject\ClassDefinition $class): void
    {
        $table = $this->getTableName($class);
        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $table));
    }

    public function createUpdateTable(DataObject\ClassDefinition $class): void
    {
        $table = $this->getTableName($class);

        $this->db->executeQuery(sprintf(
            "CREATE TABLE IF NOT EXISTS `%s` (
		  `id` int(11) UNSIGNED NOT NULL default '0',
		  `index` int(11) default '0',
          `fieldname` varchar(190) default '',
          PRIMARY KEY (`id`,`index`,`fieldname`(190)),
          INDEX `index` (`index`),
          INDEX `fieldname` (`fieldname`),
          CONSTRAINT `%s` FOREIGN KEY (`id`) REFERENCES objects (`id`) ON DELETE CASCADE
		) DEFAULT CHARSET=utf8mb4;",
            $table,
            self::getForeignKeyName($table, 'id')
        ));

        $existingColumns = $this->getValidTableColumns($table, false); // no caching of table definition
        $columnsToRemove = $existingColumns;

        DataObject\ClassDefinition\Service::updateTableDefinitions($this->tableDefinitions, ([$table]));

        $columns = [];
        foreach ($this->model->getFieldDefinitions() as $value) {
            $columns += $this->getFieldColumns($value);

            if ($value instanceof  DataObject\ClassDefinition\Data\Localizedfields) {
                $value->classSaved(
                    $class,
                    [
                        'context' => [
                            'containerType' => 'fieldcollection',
                            'containerKey' => $this->model->getKey(),
                        ],
                    ]
                );
            }
        }

        $this->updateColumns($table, $columns, uniqueWith: ['fieldname']);
        $this->removeUnusedColumns($table, $columnsToRemove, ['id', 'index', 'fieldname', ...array_keys($columns)]);
        $this->tableDefinitions = [];
    }

    public function classSaved(DataObject\ClassDefinition $classDefinition): void
    {
        $this->handleEncryption($classDefinition, [$this->getTableName($classDefinition)]);
    }
}
