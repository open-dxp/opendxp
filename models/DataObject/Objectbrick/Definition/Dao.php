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

namespace OpenDxp\Model\DataObject\Objectbrick\Definition;

use OpenDxp\Model;
use OpenDxp\Model\DataObject;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\Objectbrick\Definition $model
 */
class Dao extends Model\Dao\AbstractDao
{
    use DataObject\ClassDefinition\Helper\Dao;

    protected array $tableDefinitions = [];

    public function getTableName(DataObject\ClassDefinition $class, bool $query = false): string
    {
        if ($query) {
            return 'object_brick_query_' . $this->model->getKey() . '_' . $class->getId();
        }

        return 'object_brick_store_' . $this->model->getKey() . '_' . $class->getId();
    }

    public function getLocalizedTableName(DataObject\ClassDefinition $class, bool $query = false, string $language = 'en'): string
    {
        if ($query) {
            return 'object_brick_localized_query_' . $this->model->getKey() . '_' . $class->getId() . '_' . $language;
        }

        return 'object_brick_localized_' . $this->model->getKey() . '_' . $class->getId();
    }

    public function delete(DataObject\ClassDefinition $class): void
    {
        $table = $this->getTableName($class, false);
        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $table));

        $table = $this->getTableName($class, true);
        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $table));
    }

    public function createUpdateTable(DataObject\ClassDefinition $class): void
    {
        $tableStore = $this->getTableName($class, false);
        $tableQuery = $this->getTableName($class, true);

        $this->db->executeQuery(sprintf(
            "CREATE TABLE IF NOT EXISTS `%s` (
		  `id` int(11) UNSIGNED NOT NULL default '0',
          `fieldname` varchar(190) default '',
          PRIMARY KEY (`id`,`fieldname`),
          INDEX `id` (`id`),
          INDEX `fieldname` (`fieldname`),
          CONSTRAINT `%s` FOREIGN KEY (`id`) REFERENCES objects (`id`) ON DELETE CASCADE
		) DEFAULT CHARSET=utf8mb4;",
            $tableStore,
            self::getForeignKeyName($tableStore, 'id')
        ));

        $this->db->executeQuery(sprintf(
            "CREATE TABLE IF NOT EXISTS `%s` (
		  `id` int(11) UNSIGNED NOT NULL default '0',
          `fieldname` varchar(190) default '',
          PRIMARY KEY (`id`,`fieldname`),
          INDEX `id` (`id`),
          INDEX `fieldname` (`fieldname`),
          CONSTRAINT `%s` FOREIGN KEY (`id`) REFERENCES objects (`id`) ON DELETE CASCADE
		) DEFAULT CHARSET=utf8mb4;",
            $tableQuery,
            self::getForeignKeyName($tableQuery, 'id')
        ));

        $existingColumnsStore = $this->getValidTableColumns($tableStore, false); // no caching of table definition
        $columnsToRemoveStore = $existingColumnsStore;
        $existingColumnsQuery = $this->getValidTableColumns($tableQuery, false); // no caching of table definition
        $columnsToRemoveQuery = $existingColumnsQuery;

        DataObject\ClassDefinition\Service::updateTableDefinitions($this->tableDefinitions, ([$tableStore, $tableQuery]));

        $columnsStore = [];
        $columnsQuery = [];
        foreach ($this->model->getFieldDefinitions() as $value) {
            // relations have no column in the store table
            if (!$value->isRelationType()) {
                $columnsStore += $this->getFieldColumns($value);
            }
            $columnsQuery += $this->getFieldColumns($value, true);

            if ($value instanceof  DataObject\ClassDefinition\Data\Localizedfields) {
                $value->classSaved(
                    $class,
                    [
                        'context' => [
                            'containerType' => 'objectbrick',
                            'containerKey' => $this->model->getKey(),
                        ],
                    ]
                );
            }
        }

        $this->updateColumns($tableStore, $columnsStore);
        $this->updateColumns($tableQuery, $columnsQuery, true);
        $this->removeUnusedColumns($tableStore, $columnsToRemoveStore, ['id', 'fieldname', ...array_keys($columnsStore)]);
        $this->removeUnusedColumns($tableQuery, $columnsToRemoveQuery, ['id', 'fieldname', ...array_keys($columnsQuery)]);
    }

    public function classSaved(DataObject\ClassDefinition $classDefinition): void
    {
        $tableStore = $this->getTableName($classDefinition, false);
        $tableQuery = $this->getTableName($classDefinition, true);

        $this->handleEncryption($classDefinition, [$tableQuery, $tableStore]);
    }
}
