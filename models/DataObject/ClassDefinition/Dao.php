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

namespace OpenDxp\Model\DataObject\ClassDefinition;

use Exception;
use OpenDxp\Logger;
use OpenDxp\Model;
use OpenDxp\Model\DataObject;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\ClassDefinition $model
 */
class Dao extends Model\Dao\AbstractDao
{
    use DataObject\ClassDefinition\Helper\Dao;
    use DataObject\Traits\CompositeIndexTrait;

    /**
     * @var DataObject\ClassDefinition
     */
    protected $model;

    protected array $tableDefinitions = [];

    public function getNameById(string $id): ?string
    {
        try {
            if (!empty($id) && $name = $this->db->fetchOne('SELECT name FROM classes WHERE id = ?', [$id])) {
                return $name;
            }
        } catch (Exception) {
        }

        return null;
    }

    /**
     * @throws Model\Exception\NotFoundException
     */
    public function getIdByName(string $name): string
    {
        $id = null;

        try {
            if (!empty($name)) {
                $id = $this->db->fetchOne('SELECT id FROM classes WHERE name = ?', [$name]);
            }
        } catch (Exception $e) {
        }

        if (empty($id)) {
            throw new Model\Exception\NotFoundException(sprintf(
                'Data object class definition with name "%s" does not exist.', $name
            ), 0, $e ?? null);
        }

        return $id;
    }

    /**
     * @throws Exception
     */
    public function save(bool $isUpdate = true): void
    {
        if (!$this->model->getId() || !$isUpdate) {
            $this->create();
        }

        $this->update();
    }

    /**
     * @throws Exception
     */
    public function update(): void
    {
        $class = $this->model->getObjectVars();
        $data = [];

        foreach ($class as $key => $value) {
            if (in_array($key, $this->getValidTableColumns('classes'))) {
                $data[$key] = $value;
            }
        }

        $data['definitionModificationDate'] = $this->model->getModificationDate();

        $this->db->update('classes', $data, ['id' => $this->model->getId()]);

        $objectTable = 'object_query_' . $this->model->getId();
        $objectDatastoreTable = 'object_store_' . $this->model->getId();
        $objectDatastoreTableRelation = 'object_relations_' . $this->model->getId();

        $objectView = 'object_' . $this->model->getId();

        // create object table if not exists
        $protectedColumns = ['oo_id', 'oo_classId', 'oo_className'];
        $protectedDatastoreColumns = ['oo_id'];

        $this->db->executeQuery(sprintf(
            "CREATE TABLE IF NOT EXISTS `%s` (
			  `oo_id` int(11) UNSIGNED NOT NULL default '0',
			  `oo_classId` varchar(50) default '%s',
			  `oo_className` varchar(255) default '%s',
			  PRIMARY KEY  (`oo_id`),
			  CONSTRAINT `%s` FOREIGN KEY (`oo_id`) REFERENCES objects (`id`) ON DELETE CASCADE
			) DEFAULT CHARSET=utf8mb4;",
            $objectTable,
            $this->model->getId(),
            $this->model->getName(),
            self::getForeignKeyName($objectTable, 'oo_id')
        ));

        // update default value of classname columns
        $this->db->executeQuery(sprintf(
            "ALTER TABLE `%s` ALTER COLUMN `oo_className` SET DEFAULT '%s';",
            $objectTable,
            $this->model->getName()
        ));

        $this->db->executeQuery(sprintf(
            "CREATE TABLE IF NOT EXISTS `%s` (
			  `oo_id` int(11) UNSIGNED NOT NULL default '0',
			  PRIMARY KEY  (`oo_id`),
			  CONSTRAINT `%s` FOREIGN KEY (`oo_id`) REFERENCES objects (`id`) ON DELETE CASCADE
			) DEFAULT CHARSET=utf8mb4;",
            $objectDatastoreTable,
            self::getForeignKeyName($objectDatastoreTable, 'oo_id')
        ));

        $this->db->executeQuery(sprintf(
            "CREATE TABLE IF NOT EXISTS `%s` (
              `id` BIGINT(20) NOT NULL PRIMARY KEY  AUTO_INCREMENT,
              `src_id` int(11) UNSIGNED NOT NULL DEFAULT '0',
              `dest_id` int(11) UNSIGNED NOT NULL DEFAULT '0',
              `type` enum('object', 'asset','document') NOT NULL,
              `fieldname` varchar(70) NOT NULL DEFAULT '0',
              `index` int(11) unsigned NOT NULL DEFAULT '0',
              `ownertype` enum('object','fieldcollection','localizedfield','objectbrick') NOT NULL DEFAULT 'object',
              `ownername` varchar(70) NOT NULL DEFAULT '',
              `position` varchar(70) NOT NULL DEFAULT '0',
              INDEX `forward_lookup` (`src_id`, `ownertype`, `ownername`, `position`),
              INDEX `reverse_lookup` (`dest_id`, `type`),
              INDEX `fieldname` (`fieldname`),
			  CONSTRAINT `%s` FOREIGN KEY (`src_id`) REFERENCES objects (`id`) ON DELETE CASCADE
        ) DEFAULT CHARSET=utf8mb4;",
            $objectDatastoreTableRelation,
            self::getForeignKeyName($objectDatastoreTableRelation, 'src_id')
        ));

        $this->handleEncryption($this->model, [$objectTable, $objectDatastoreTable, $objectDatastoreTableRelation]);

        $existingColumns = $this->getValidTableColumns($objectTable, false); // no caching of table definition
        $existingDatastoreColumns = $this->getValidTableColumns($objectDatastoreTable, false); // no caching of table definition

        $columnsToRemove = $existingColumns;
        $datastoreColumnsToRemove = $existingDatastoreColumns;

        DataObject\ClassDefinition\Service::updateTableDefinitions($this->tableDefinitions, [$objectTable, $objectDatastoreTable]);

        // add non existing columns in the table
        foreach ($this->model->getFieldDefinitions() as $key => $value) {
            if ($value instanceof DataObject\ClassDefinition\Data\ResourcePersistenceAwareInterface) {
                // if a datafield requires more than one column in the datastore table => only for non-relation types
                if (!$value->isRelationType()) {
                    if (is_array($value->getColumnType())) {
                        foreach ($value->getColumnType() as $fkey => $fvalue) {
                            $this->addModifyColumn($objectDatastoreTable, $key . '__' . $fkey, $fvalue, '', 'NULL');
                            $protectedDatastoreColumns[] = $key . '__' . $fkey;
                        }
                    } elseif ($value->getColumnType()) {
                        $this->addModifyColumn($objectDatastoreTable, $key, $value->getColumnType(), '', 'NULL');
                        $protectedDatastoreColumns[] = $key;
                    }
                }

                $this->addIndexToField($value, $objectDatastoreTable, 'getColumnType', true);
            }

            if ($value instanceof DataObject\ClassDefinition\Data\QueryResourcePersistenceAwareInterface) {
                // if a datafield requires more than one column in the query table
                if (is_array($value->getQueryColumnType())) {
                    foreach ($value->getQueryColumnType() as $fkey => $fvalue) {
                        $this->addModifyColumn($objectTable, $key . '__' . $fkey, $fvalue, '', 'NULL');
                        $protectedColumns[] = $key . '__' . $fkey;
                    }
                } elseif ($value->getQueryColumnType()) {
                    $this->addModifyColumn($objectTable, $key, $value->getQueryColumnType(), '', 'NULL');
                    $protectedColumns[] = $key;
                }

                $this->addIndexToField($value, $objectTable, 'getQueryColumnType');
            }
        }

        // remove unused columns in the table
        $this->removeUnusedColumns($objectTable, $columnsToRemove, $protectedColumns);
        $this->removeUnusedColumns($objectDatastoreTable, $datastoreColumnsToRemove, $protectedDatastoreColumns);

        // remove / cleanup unused relations
        foreach ($columnsToRemove as $value) {
            if (!in_array(strtolower($value), array_map(strtolower(...), $protectedColumns))) {
                $this->db->delete($objectDatastoreTableRelation, ['fieldname' => $value, 'ownertype' => 'object']);
                // @TODO: remove localized fields and fieldcollections
            }
        }

        // create view
        try {
            //$this->db->executeQuery('CREATE OR REPLACE VIEW `' . $objectView . '` AS SELECT * FROM `objects` left JOIN `' . $objectTable . '` ON `objects`.`id` = `' . $objectTable . '`.`oo_id` WHERE `objects`.`classId` = ' . $this->model->getId() . ';');
            $this->db->executeQuery(sprintf('CREATE OR REPLACE VIEW `%s` AS SELECT * FROM `%s` JOIN `objects` ON `objects`.`id` = `%s`.`oo_id`;', $objectView, $objectTable, $objectTable));
        } catch (Exception $e) {
            Logger::debug((string) $e);
        }

        $this->updateCompositeIndices($objectDatastoreTable, 'store', $this->model->getCompositeIndices());
        $this->updateCompositeIndices($objectTable, 'query', $this->model->getCompositeIndices());

        $this->tableDefinitions = [];
    }

    /**
     * Create a new record for the object in database
     */
    public function create(): void
    {
        $this->db->insert(
            'classes',
            [
                'name' => $this->model->getName(),
                'id' => $this->model->getId(),
                'definitionModificationDate' => $this->model->getModificationDate(),
            ]
        );
    }

    /**
     * Deletes object from database
     */
    public function delete(): void
    {
        $this->db->delete('classes', ['id' => $this->model->getId()]);

        $objectTable = 'object_query_' . $this->model->getId();
        $objectDatastoreTable = 'object_store_' . $this->model->getId();
        $objectDatastoreTableRelation = 'object_relations_' . $this->model->getId();
        $objectMetadataTable = 'object_metadata_' . $this->model->getId();

        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $objectTable));
        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $objectDatastoreTable));
        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $objectDatastoreTableRelation));
        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $objectMetadataTable));

        $this->db->executeQuery(sprintf('DROP VIEW IF EXISTS `object_%s`', $this->model->getId()));

        // delete data
        $this->db->delete('objects', ['classId' => $this->model->getId()]);

        $id = $this->model->getId();

        foreach ($this->getContainerTables('object_collection_', $id) as $table) {
            $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $table));
        }

        foreach ($this->getLocalizedTables('object_localized_', $id) as $view) {
            $this->db->executeQuery(sprintf('DROP VIEW IF EXISTS `%s`', $view));
        }

        foreach ($this->getLocalizedTables('object_localized_query_', $id) as $table) {
            $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $table));
        }

        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS object_localized_data_%s', $this->model->getId()));

        foreach ($this->getContainerTables('object_brick_', $id) as $table) {
            $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS `%s`', $table));
        }

        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS object_classificationstore_data_%s', $this->model->getId()));
        $this->db->executeQuery(sprintf('DROP TABLE IF EXISTS object_classificationstore_groups_%s', $this->model->getId()));

        // clean slug table
        DataObject\Data\UrlSlug::handleClassDeleted($this->model->getId());
    }

    /**
     * @internal
     *
     * Returns the localized tables or views of a class per language, e.g. object_localized_query_ACC_en.
     * A table of a class with a longer ID like ACC_de (object_localized_query_ACC_de_en) is not included.
     *
     * @return list<string>
     */
    public function getLocalizedTables(string $prefix, string $id): array
    {
        $otherPrefixes = [];
        foreach ($this->db->fetchFirstColumn('SELECT id FROM classes') as $otherId) {
            if (str_starts_with(strtolower($otherId), strtolower($id . '_'))) {
                $otherPrefixes[] = strtolower($prefix . $otherId . '_');
            }
        }

        $pattern = $this->escapeLike($prefix . $id . '_') . '%';
        $tables = $this->db->fetchFirstColumn('SHOW TABLES LIKE ?', [$pattern]);

        return array_values(array_filter(
            $tables,
            function (string $table) use ($otherPrefixes): bool {
                foreach ($otherPrefixes as $otherPrefix) {
                    if (str_starts_with(strtolower($table), $otherPrefix)) {
                        return false;
                    }
                }

                return true;
            },
        ));
    }

    /**
     * Returns the field collection or object brick tables of a class, e.g. object_collection_Features_ACC.
     * A table of a class with a longer ID like X_ACC (object_collection_Features_X_ACC) is not included.
     *
     * @return list<string>
     */
    private function getContainerTables(string $prefix, string $id): array
    {
        $otherSuffixes = [];
        foreach ($this->db->fetchFirstColumn('SELECT id FROM classes') as $otherId) {
            if (str_ends_with(strtolower($otherId), strtolower('_' . $id))) {
                $otherSuffixes[] = strtolower('_' . $otherId);
            }
        }

        $pattern = $this->escapeLike($prefix) . '%' . $this->escapeLike('_' . $id);
        $tables = $this->db->fetchFirstColumn('SHOW TABLES LIKE ?', [$pattern]);

        return array_values(array_filter(
            $tables,
            function (string $table) use ($otherSuffixes): bool {
                foreach ($otherSuffixes as $otherSuffix) {
                    if (str_ends_with(strtolower($table), $otherSuffix)) {
                        return false;
                    }
                }

                return true;
            },
        ));
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /**
     * Update the class name in all object
     */
    public function updateClassNameInObjects(string $newName): void
    {
        $this->db->update('objects', ['className' => $newName], ['classId' => $this->model->getId()]);

        $this->db->executeStatement(
            sprintf('UPDATE %s SET oo_classname = :className', $this->db->quoteIdentifier('object_query_' . $this->model->getId())),
            ['className' => $newName]
        );
    }

    public function getNameByIdIgnoreCase(string $id): ?string
    {
        if ($id === '') {
            return null;
        }
        if ($name = $this->db->fetchOne('SELECT name FROM classes WHERE LOWER(id) = ?', [strtolower($id)])) {
            return $name;
        }

        return null;
    }
}
