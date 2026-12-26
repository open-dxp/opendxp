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

namespace OpenDxp\Model\DataObject\Fieldcollection;

use Exception;
use OpenDxp;
use OpenDxp\Logger;
use OpenDxp\Model;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\DataObject\ClassDefinition\Data\CustomResourcePersistingInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\LazyLoadingSupportInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\ResourcePersistenceAwareInterface;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\Fieldcollection $model
 */
class Dao extends Model\Dao\AbstractDao
{
    public function save(DataObject\Concrete $object, array $params = []): array
    {
        return $this->delete($object, true);
    }

    /**
     * @return DataObject\Fieldcollection\Data\AbstractData[]
     */
    public function load(DataObject\Concrete $object): array
    {
        /** @var DataObject\ClassDefinition\Data\Fieldcollections $fieldDef */
        $fieldDef = $object->getClass()->getFieldDefinition($this->model->getFieldname(), ['suppressEnrichment' => true]);
        $object->__objectAwareFields[$this->model->getFieldname()] = true;

        $values = [];

        $definitions = [];
        $tableNames = [];
        foreach ($fieldDef->getAllowedTypes() as $type) {
            if ($definition = DataObject\Fieldcollection\Definition::getByKey($type)) {
                $definitions[$type] = $definition;
                $tableNames[$type] = $definition->getTableName($object->getClass());
            }
        }

        foreach ($this->getTablesWithData($object, $tableNames) as $type => $tableName) {
            $definition = $definitions[$type];

            try {
                $results = $this->db->fetchAllAssociative(
                    sprintf('SELECT * FROM %s WHERE id = ? AND fieldname = ? ORDER BY `index` ASC', $tableName),
                    [$object->getId(), $this->model->getFieldname()]
                );
            } catch (Exception) {
                $results = [];
            }

            $fieldDefinitions = $definition->getFieldDefinitions(['suppressEnrichment' => true]);
            $collectionClass = '\\OpenDxp\\Model\\DataObject\\Fieldcollection\\Data\\' . ucfirst($type);
            $modelFactory = OpenDxp::getContainer()->get('opendxp.model.factory');

            foreach ($results as $result) {
                /** @var DataObject\Fieldcollection\Data\AbstractData $collection */
                $collection = $modelFactory->build($collectionClass);
                $collection->setIndex($result['index']);
                $collection->setFieldname($result['fieldname']);
                $collection->setObject($object);

                foreach ($fieldDefinitions as $key => $fd) {
                    $params = [
                        'context' => [
                            'object' => $object,
                            'containerType' => 'fieldcollection',
                            'containerKey' => $type,
                            'fieldname' => $this->model->getFieldname(),
                            'index' => $result['index'],
                        ],
                        'owner' => $collection,
                        'fieldname' => $key,
                    ];

                    if ($fd instanceof CustomResourcePersistingInterface) {
                        $doLoad = true;
                        if ($fd instanceof LazyLoadingSupportInterface && $fd->getLazyLoading()) {
                            $doLoad = false;
                        }

                        if ($doLoad) {
                            // datafield has it's own loader
                            $value = $fd->load(
                                $collection,
                                $params
                            );

                            if ($value === 0 || !empty($value)) {
                                $collection->setValue($key, $value);
                                $collection->markFieldDirty($key, false);
                            }
                        }
                    }
                    if ($fd instanceof ResourcePersistenceAwareInterface) {
                        if (is_array($fd->getColumnType())) {
                            $multidata = [];
                            foreach (array_keys($fd->getColumnType()) as $fkey) {
                                $multidata[$key . '__' . $fkey] = $result[$key . '__' . $fkey];
                            }
                            $collection->setValue($key, $fd->getDataFromResource($multidata, $object, $params));
                        } else {
                            $collection->setValue($key, $fd->getDataFromResource($result[$key], $object, $params));
                        }
                    }
                }

                $values[] = $collection;
            }
        }

        $orderedValues = [];
        foreach ($values as $value) {
            $orderedValues[$value->getIndex()] = $value;
        }

        ksort($orderedValues);

        $this->model->setItems($orderedValues);

        return $orderedValues;
    }

    /**
     * @param bool $saveMode true if called from save method
     *
     * @return array{saveLocalizedRelations?: true, saveFieldcollectionRelations?: true}
     */
    public function delete(DataObject\Concrete $object, bool $saveMode = false): array
    {
        /** @var DataObject\ClassDefinition\Data\Fieldcollections $fieldDef */
        $fieldDef = $object->getClass()->getFieldDefinition($this->model->getFieldname(), ['suppressEnrichment' => true]);
        $hasLocalizedFields = false;

        foreach ($fieldDef->getAllowedTypes() as $type) {
            if (!$definition = DataObject\Fieldcollection\Definition::getByKey($type)) {
                continue;
            }

            if ($definition->getFieldDefinition('localizedfields')) {
                $hasLocalizedFields = true;
            }

            $tableName = $definition->getTableName($object->getClass());

            try {
                $dataExists = $this->db->fetchOne(
                    sprintf('SELECT `id` FROM `%s` WHERE `id` = ? AND `fieldname` = ? LIMIT 1', $tableName),
                    [$object->getId(), $this->model->getFieldname()]
                );
                if ($dataExists) {
                    $this->db->delete($tableName, [
                        'id' => $object->getId(),
                        'fieldname' => $this->model->getFieldname(),
                    ]);
                }
            } catch (Exception $e) {
                // create definition if it does not exist
                $definition->createUpdateTable($object->getClass());
            }

            if ($definition->getFieldDefinition('localizedfields', ['suppressEnrichment' => true])) {
                $tableName = $definition->getLocalizedTableName($object->getClass());

                try {
                    $dataExists = $this->db->fetchOne(
                        sprintf('SELECT `ooo_id` FROM `%s` WHERE `ooo_id` = ? AND `fieldname` = ? LIMIT 1', $tableName),
                        [$object->getId(), $this->model->getFieldname()]
                    );
                    if ($dataExists) {
                        $this->db->delete($tableName, [
                            'ooo_id' => $object->getId(),
                            'fieldname' => $this->model->getFieldname(),
                        ]);
                    }
                } catch (Exception $e) {
                    Logger::error((string) $e);
                }
            }

            $childDefinitions = $definition->getFieldDefinitions(['suppressEnrichment' => true]);

            foreach ($childDefinitions as $fd) {

                if (
                    $fd instanceof DataObject\ClassDefinition\Data\Relations\AbstractRelations &&
                    !$this->model->isFieldDirty('_self') &&
                    !DataObject::isDirtyDetectionDisabled()
                ) {
                    continue;
                }

                if ($fd instanceof CustomResourcePersistingInterface) {
                    $fd->delete(
                        $object,
                        [
                            'isUpdate' => $saveMode,
                            'context' => [
                                'containerType' => 'fieldcollection',
                                'containerKey' => $type,
                                'fieldname' => $this->model->getFieldname(),
                            ],
                        ]
                    );
                }
            }
        }

        $isDirty = $this->model->isFieldDirty('_self');

        if (!$isDirty && $items = $this->model->getItems()) {
            /** @var Model\Element\DirtyIndicatorInterface $item */
            foreach ($items as $item) {
                if ($item->hasDirtyFields()) {
                    $this->model->markFieldDirty('_self');

                    break;
                }
            }
        }

        if (!$this->model->isFieldDirty('_self') && !DataObject::isDirtyDetectionDisabled()) {
            return [];
        }

        if ($saveMode && (!DataObject::isDirtyDetectionDisabled() && !$this->model->hasDirtyFields() && $hasLocalizedFields)) {
            // always empty localized fields
            $this->db->executeStatement(
                sprintf('DELETE FROM object_relations_%s WHERE (ownertype = "localizedfield" AND ownername LIKE ? AND src_id = ?)', $object->getClassId()),
                ['/fieldcollection~' . $this->model->getFieldname() . '/%', $object->getId()]
            );

            return ['saveLocalizedRelations' => true];
        }

        // empty relation table
        $this->db->executeStatement(
            sprintf('DELETE FROM object_relations_%s WHERE (ownertype = "fieldcollection" AND ownername = ? AND src_id = ?)', $object->getClassId()),
            [$this->model->getFieldname(), $object->getId()]
        );
        $this->db->executeStatement(
            sprintf('DELETE FROM object_relations_%s WHERE (ownertype = "localizedfield" AND ownername LIKE ? AND src_id = ?)', $object->getClassId()),
            ['/fieldcollection~' . $this->model->getFieldname() . '/%', $object->getId()]
        );

        return ['saveFieldcollectionRelations' => true, 'saveLocalizedRelations' => true];
    }

    /**
     * A field can allow many types while an object uses only a few of them. One query finds those, instead of one query
     * for each allowed type.
     *
     * @param array<string, string> $tableNames type => table
     *
     * @return array<string, string>
     */
    protected function getTablesWithData(DataObject\Concrete $object, array $tableNames): array
    {
        if (count($tableNames) < 3) {
            return $tableNames;
        }

        $selects = [];
        $parameters = [];
        foreach ($tableNames as $type => $tableName) {
            $selects[] = sprintf('SELECT ? FROM %s WHERE id = ? AND fieldname = ?', $this->db->quoteIdentifier($tableName));
            array_push($parameters, $type, $object->getId(), $this->model->getFieldname());
        }

        try {
            $types = $this->db->fetchFirstColumn(implode(' UNION ', $selects), $parameters);
        } catch (Exception) {
            // load() handles the errors of a single table
            return $tableNames;
        }

        return array_intersect_key($tableNames, array_flip($types));
    }
}
