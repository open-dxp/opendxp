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

namespace OpenDxp\Model\DataObject\Objectbrick\Data;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Exception;
use OpenDxp\Db;
use OpenDxp\Db\Helper;
use OpenDxp\Model;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\DataObject\ClassDefinition\Data\CustomResourcePersistingInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\QueryResourcePersistenceAwareInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\ResourcePersistenceAwareInterface;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\Objectbrick\Data\AbstractData $model
 */
class Dao extends Model\Dao\AbstractDao
{
    protected ?DataObject\Concrete\Dao\InheritanceHelper $inheritanceHelper = null;

    /**
     * @throws Exception
     */
    public function save(DataObject\Concrete $object, array $params = []): void
    {
        // HACK: set the opendxp admin mode to false to get the inherited values from parent if this source one is empty
        $inheritedValues = DataObject::doGetInheritedValues();

        $storetable = $this->model->getDefinition()->getTableName($object->getClass(), false);
        $querytable = $this->model->getDefinition()->getTableName($object->getClass(), true);

        $this->inheritanceHelper = new DataObject\Concrete\Dao\InheritanceHelper($object->getClassId(), 'id', $storetable, $querytable, null, 'id');

        try {
            DataObject::setGetInheritedValues(false);

            $fieldDefinitions = $this->model->getDefinition()->getFieldDefinitions();

            $data = [];
            $data['id'] = $object->getId();
            $data['fieldname'] = $this->model->getFieldname();

            $dirtyRelations = [];
            $db = Db::get();

            if (($params['isUpdate'] ?? false) === false && $this->model->getObject()->getClass()->getAllowInherit()) {
                // if this is a fresh object, then we don't need the check
                $isBrickUpdate = false; // used to indicate whether we want to consider the default value
            } else {
                // or brick has been added
                $existsResult = $this->db->fetchOne(
                    sprintf('SELECT id FROM %s WHERE id = ? LIMIT 1', $storetable),
                    [$object->getId()]
                );

                $isBrickUpdate = (bool)$existsResult; // used to indicate whether we want to consider the default value
            }

            foreach ($fieldDefinitions as $fieldName => $fd) {
                $getter = 'get' . ucfirst($fd->getName());

                if ($fd instanceof CustomResourcePersistingInterface) {
                    // for fieldtypes which have their own save algorithm eg. relational data-types, ...
                    $fd->save($this->model,
                        [...$params, 'context' => [
                            'containerType' => 'objectbrick',
                            'containerKey' => $this->model->getType(),
                            'fieldname' => $this->model->getFieldname(),
                        ], 'isUpdate' => $isBrickUpdate, 'owner' => $this->model, 'fieldname' => $fieldName]);
                }

                if ($fd instanceof ResourcePersistenceAwareInterface) {
                    $fieldDefinitionParams = [
                        'owner' => $this->model, //\OpenDxp\Model\DataObject\Objectbrick\Data\Dao
                        'fieldname' => $fieldName,
                        'isUpdate' => $isBrickUpdate,
                        'context' => [
                            'containerType' => 'objectbrick',
                            'containerKey' => $this->model->getType(),
                            'fieldname' => $this->model->getFieldname(),
                        ],
                    ];
                    if (is_array($fd->getColumnType())) {
                        $insertDataArray = $fd->getDataForResource($this->model->$getter(), $object, $fieldDefinitionParams);
                        $data = [...$data, ...$insertDataArray];
                        $this->model->set($fieldName, $fd->getDataFromResource($insertDataArray, $object, $fieldDefinitionParams));
                    } else {
                        $insertData = $fd->getDataForResource($this->model->$getter(), $object, $fieldDefinitionParams);
                        $data[$fieldName] = $insertData;
                        $this->model->set($fieldName, $fd->getDataFromResource($insertData, $object, $fieldDefinitionParams));
                    }

                    $this->model->markFieldDirty($fieldName, false);
                }
            }

            if ($isBrickUpdate) {
                $this->db->update($storetable, Helper::quoteDataIdentifiers($this->db, $data), ['id' => $object->getId()]);
            } else {
                $this->db->insert($storetable, Helper::quoteDataIdentifiers($this->db, $data));
            }

            // get data for query table
            // $tableName = $this->model->getDefinition()->getTableName($object->getClass(), true);
            // this is special because we have to call each getter to get the inherited values from a possible parent object

            $data = [];
            $data['id'] = $object->getId();
            $data['fieldname'] = $this->model->getFieldname();

            $this->inheritanceHelper->resetFieldsToCheck();
            $oldRows = $this->db->fetchAllAssociative(
                sprintf('SELECT * FROM %s WHERE id = ?', $querytable),
                [$object->getId()]
            );
            $oldData = $oldRows[0] ?? false;

            $inheritanceEnabled = $object->getClass()->getAllowInherit();
            $parentData = null;
            if ($inheritanceEnabled) {
                // get the next suitable parent for inheritance
                $parentForInheritance = $object->getNextParentForInheritance();
                if ($parentForInheritance) {
                    // we don't use the getter (built in functionality to get inherited values) because we need to avoid race conditions
                    // we cannot DataObject::setGetInheritedValues(true); and then $this->model->$method();
                    // so we select the data from the parent object using FOR UPDATE, which causes a lock on this row
                    // so the data of the parent cannot be changed while this transaction is on progress
                    $parentData = $this->db->fetchAssociative(
                        sprintf('SELECT * FROM %s WHERE id = ? FOR UPDATE', $querytable),
                        [$parentForInheritance->getId()]
                    );
                }
            }

            foreach ($fieldDefinitions as $key => $fd) {
                if ($fd instanceof QueryResourcePersistenceAwareInterface) {
                    $method = 'get' . $key;
                    $fieldValue = $this->model->$method();
                    $insertData = $fd->getDataForQueryResource($fieldValue, $object);
                    $isEmpty = $fd->isEmpty($fieldValue);

                    if (is_array($insertData)) {
                        $columnNames = array_keys($insertData);
                        $data = [...$data, ...$insertData];
                    } else {
                        $columnNames = [$key];
                        $data[$key] = $insertData;
                    }

                    // if the current value is empty and we have data from the parent, we just use it
                    if ($isEmpty && $parentData) {
                        foreach ($columnNames as $columnName) {
                            if (array_key_exists($columnName, $parentData)) {
                                $data[$columnName] = $parentData[$columnName];
                                if (is_array($insertData)) {
                                    $insertData[$columnName] = $parentData[$columnName];
                                } else {
                                    $insertData = $parentData[$columnName];
                                }
                            }
                        }
                    }

                    if ($inheritanceEnabled) {

                        //get changed fields for inheritance
                        if ($fd instanceof DataObject\ClassDefinition\Data\CalculatedValue) {
                            // nothing to do
                            continue;
                        }

                        if ($fd->isRelationType()) {
                            if (is_array($insertData)) {
                                $doInsert = false;
                                foreach ($insertData as $insertDataKey => $insertDataValue) {
                                    $oldDataValue = $oldData[$insertDataKey] ?? null;
                                    $parentDataValue = $parentData[$insertDataKey] ?? null;
                                    if ($isEmpty && $oldDataValue == $parentDataValue) {
                                        // do nothing, ... value is still empty and parent data is equal to current data in query table
                                    } elseif ($oldDataValue != $insertDataValue) {
                                        $doInsert = true;

                                        break;
                                    }
                                }

                                if ($doInsert) {
                                    $this->inheritanceHelper->addRelationToCheck($key, $fd, array_keys($insertData));
                                }
                            } else {
                                $oldDataValue = $oldData[$key] ?? null;
                                $parentDataValue = $parentData[$key] ?? null;
                                if ($isEmpty && $oldDataValue == $parentDataValue) {
                                    // do nothing, ... value is still empty and parent data is equal to current data in query table
                                } elseif ($oldDataValue != $insertData) {
                                    $this->inheritanceHelper->addRelationToCheck($key, $fd);
                                }
                            }
                        } elseif (is_array($insertData)) {
                            foreach ($insertData as $insertDataKey => $insertDataValue) {
                                $oldDataValue = $oldData[$insertDataKey] ?? null;
                                $parentDataValue = $parentData[$insertDataKey] ?? null;
                                if ($isEmpty && $oldDataValue == $parentDataValue) {
                                    // do nothing, ... value is still empty and parent data is equal to current data in query table
                                } elseif ($oldDataValue != $insertDataValue) {
                                    $this->inheritanceHelper->addFieldToCheck($insertDataKey, $fd);
                                }
                            }
                        } else {
                            $oldDataValue = $oldData[$key] ?? null;
                            $parentDataValue = $parentData[$key] ?? null;
                            if ($isEmpty && $oldDataValue == $parentDataValue) {
                                // do nothing, ... value is still empty and parent data is equal to current data in query table
                            } elseif ($oldDataValue != $insertData) {
                                // data changed, do check and update
                                $this->inheritanceHelper->addFieldToCheck($key, $fd);
                            }
                        }
                    }
                }
            }

            // Deleting before the parent row is locked could cause a deadlock with a save of the parent.
            $this->moveRowsOfFormerFields($object, $querytable, $oldRows);
            Helper::insertOrUpdateByPrimaryKey($this->db, $querytable, $data);

            if ($inheritanceEnabled) {
                $this->inheritanceHelper->doUpdate($object->getId(), true,
                    ['inheritanceRelationContext' => [
                        'ownertype' => 'objectbrick',
                    ]]);
            }
            $this->inheritanceHelper->resetFieldsToCheck();
        } finally {
            // HACK: see a few lines above!
            DataObject::setGetInheritedValues($inheritedValues);
        }
    }

    public function delete(DataObject\Concrete $object): void
    {
        // update data for store table
        $storeTable = $this->model->getDefinition()->getTableName($object->getClass(), false);
        $this->db->delete($storeTable, ['id' => $object->getId()]);

        // update data for query table
        $queryTable = $this->model->getDefinition()->getTableName($object->getClass(), true);

        $oldData = $this->db->fetchAssociative(
            sprintf('SELECT * FROM %s WHERE id = ?', $queryTable),
            [$object->getId()]
        );
        $this->db->delete($queryTable, ['id' => $object->getId()]);

        //update data for relations table
        $this->db->delete('object_relations_' . $object->getClassId(), [
            'src_id' => $object->getId(),
            'ownertype' => 'objectbrick',
            'ownername' => $this->model->getFieldname(),
            'position' => $this->model->getType(),
        ]);

        $this->inheritanceHelper = new DataObject\Concrete\Dao\InheritanceHelper($object->getClassId(), 'id', $storeTable, $queryTable);
        $this->inheritanceHelper->resetFieldsToCheck();

        $objectVars = $this->model->getObjectVars();

        foreach ($objectVars as $key => $value) {
            $fd = $this->model->getDefinition()->getFieldDefinition($key);

            if ($fd) {
                if ($fd instanceof DataObject\ClassDefinition\Data\Localizedfields) {
                    $localizedFieldDao = new DataObject\Localizedfield\Dao();
                    $localizedFieldDao->configure();

                    $fakeModel = new DataObject\Localizedfield();
                    $fakeModel->setObject($object);
                    $fakeModel->setContext([
                        'containerType' => 'objectbrick',
                        'containerKey' => $this->model->getType(),
                        'fieldname' => $this->model->getFieldname(),
                    ]);
                    $localizedFieldDao->setModel($fakeModel);
                    $localizedFieldDao->delete();

                    continue;
                }

                if ($fd instanceof QueryResourcePersistenceAwareInterface) {
                    //exclude untouchables if value is not an array - this means data has not been loaded
                    //get changed fields for inheritance
                    if ($fd instanceof DataObject\ClassDefinition\Data\CalculatedValue) {
                        continue;
                    }

                    if (!empty($oldData[$key])) {
                        if ($fd->isRelationType()) {
                            $this->inheritanceHelper->addRelationToCheck($key, $fd);
                        } else {
                            $this->inheritanceHelper->addFieldToCheck($key, $fd);
                        }
                    }

                    if ($fd instanceof CustomResourcePersistingInterface) {
                        $fd->delete($object);
                    }
                }
            }
        }

        $this->inheritanceHelper->doDelete($object->getId());

        $this->inheritanceHelper->resetFieldsToCheck();
    }

    public function getRelationData(string $field, bool $forOwner, ?string $remoteClassId = null): array
    {
        $id = $this->model->getObject()->getId();
        $classId = $remoteClassId ?: $this->model->getObject()->getClassId();

        $params = [$field, $id, $field, $id, $field, $id];

        $dest = 'dest_id';
        $src = 'src_id';
        if (!$forOwner) {
            $dest = 'src_id';
            $src = 'dest_id';
        }

        // Raw SQL: UNION of 3 queries across objects/assets/documents — not expressible in QB
        return $this->db->fetchAllAssociative(
            sprintf(
                'SELECT r.%1$s as dest_id, r.%1$s as id, r.type, o.className as subtype, concat(o.path ,o.key) as `path`, r.index, o.published
            FROM objects o, object_relations_%2$s r
            WHERE r.fieldname= ?
            AND r.ownertype = "objectbrick"
            AND r.%3$s = ?
            AND o.id = r.%1$s
            AND (position = "%4$s" OR position IS NULL OR position = "")
            AND r.type="object"

            UNION SELECT r.%1$s as dest_id, r.%1$s as id, r.type, a.type as subtype, concat(a.path,a.filename) as `path`, r.index, "null" as published
            FROM assets a, object_relations_%2$s r
            WHERE r.fieldname= ?
            AND r.ownertype = "objectbrick"
            AND r.%3$s = ?
            AND a.id = r.%1$s
            AND (position = "%4$s" OR position IS NULL OR position = "")
            AND r.type="asset"

            UNION SELECT r.%1$s as dest_id, r.%1$s as id, r.type, d.type as subtype, concat(d.path,d.key) as `path`, r.index, d.published as published
            FROM documents d, object_relations_%2$s r
            WHERE r.fieldname= ?
            AND r.ownertype = "objectbrick"
            AND r.%3$s = ?
            AND d.id = r.%1$s
            AND (position = "%4$s" OR position IS NULL OR position = "")
            AND r.type="document"

            ORDER BY `index` ASC',
                $dest, $classId, $src, $this->model->getType()
            ),
            $params
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function moveRowsOfFormerFields(DataObject\Concrete $object, string $queryTable, array $rows): void
    {
        $formerFields = [];
        foreach ($rows as $row) {
            $field = $object->getClass()->getFieldDefinition($row['fieldname'], ['suppressEnrichment' => true]);

            if (
                !$field instanceof DataObject\ClassDefinition\Data\Objectbricks ||
                !in_array($this->model->getType(), $field->getAllowedTypes(), true)
            ) {
                $formerFields[] = $row['fieldname'];
            }
        }

        if ($formerFields === []) {
            return;
        }

        $this->db->executeStatement(
            sprintf('DELETE FROM %s WHERE id = ? AND fieldname IN (?)', $queryTable),
            [$object->getId(), $formerFields],
            [ParameterType::INTEGER, ArrayParameterType::STRING]
        );

        if ($object->getClass()->getAllowInherit()) {
            // A row of a second former field would be a duplicate after the first one moved.
            $this->db->executeStatement(
                sprintf('UPDATE IGNORE %s SET fieldname = ? WHERE id IN (?) AND fieldname IN (?)', $queryTable),
                [$this->model->getFieldname(), $this->getInheritingIds($object, $queryTable), $formerFields],
                [ParameterType::STRING, ArrayParameterType::INTEGER, ArrayParameterType::STRING]
            );
        }
    }

    /**
     * Returns the descendants up to the first one with a row in the current field. Its own save moves the rows below it.
     *
     * @return list<int>
     */
    private function getInheritingIds(DataObject\Concrete $object, string $queryTable): array
    {
        $query = <<<'SQL'
            WITH RECURSIVE descendants(id) AS (
                SELECT child.id
                FROM objects child
                LEFT JOIN %1$s brick ON brick.id = child.id AND brick.fieldname = :fieldname
                WHERE child.parentId = :id
                AND brick.id IS NULL
                UNION ALL
                SELECT child.id
                FROM objects child
                INNER JOIN descendants ON child.parentId = descendants.id
                LEFT JOIN %1$s brick ON brick.id = child.id AND brick.fieldname = :fieldname
                WHERE brick.id IS NULL
            )
            SELECT id
            FROM descendants
            SQL;

        return $this->db->fetchFirstColumn(sprintf($query, $queryTable), [
            'id' => $object->getId(),
            'fieldname' => $this->model->getFieldname(),
        ]);
    }
}
