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

namespace OpenDxp\Model\DataObject\Objectbrick;

use Exception;
use OpenDxp\Model;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\DataObject\ClassDefinition\Data\CustomResourcePersistingInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\LazyLoadingSupportInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\ResourcePersistenceAwareInterface;
use Override;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\Objectbrick $model
 */
class Dao extends Model\DataObject\Fieldcollection\Dao
{
    #[Override]
    public function load(DataObject\Concrete $object, array $params = []): array
    {
        /** @var DataObject\ClassDefinition\Data\Objectbricks $fieldDef */
        $fieldDef = $object->getClass()->getFieldDefinition($this->model->getFieldname());

        $object->__objectAwareFields[$this->model->getFieldname()] = true;

        $values = [];

        $definitions = [];
        $tableNames = [];
        foreach ($fieldDef->getAllowedTypes() as $type) {
            if ($definition = DataObject\Objectbrick\Definition::getByKey($type)) {
                $definitions[$type] = $definition;
                $tableNames[$type] = $definition->getTableName($object->getClass(), false);
            }
        }

        foreach ($this->getTablesWithData($object, $tableNames) as $type => $tableName) {
            $definition = $definitions[$type];

            try {
                $results = $this->db->fetchAllAssociative(
                    sprintf('SELECT * FROM %s WHERE id = ? AND fieldname = ?', $tableName),
                    [$object->getId(), $this->model->getFieldname()]
                );
            } catch (Exception) {
                $results = [];
            }

            $fieldDefinitions = $definition->getFieldDefinitions(['object' => $object, 'suppressEnrichment' => true]);
            $brickClass = '\\OpenDxp\\Model\\DataObject\\Objectbrick\\Data\\' . ucfirst($type);

            foreach ($results as $result) {
                $brick = new $brickClass($object);
                $brick->setFieldname($result['fieldname']);
                $brick->setObject($object);

                foreach ($fieldDefinitions as $key => $fd) {
                    $context = [];
                    $context['object'] = $object;
                    $context['containerType'] = 'objectbrick';
                    $context['containerKey'] = $brick->getType();
                    $context['brickField'] = $key;
                    $context['fieldname'] = $brick->getFieldname();
                    $params['context'] = $context;
                    $params['owner'] = $this->model;
                    $params['fieldname'] = $key;

                    if ($fd instanceof CustomResourcePersistingInterface) {
                        $doLoad = true;

                        if ($fd instanceof LazyLoadingSupportInterface && $fd->getLazyLoading()) {
                            $doLoad = false;
                        }

                        if ($doLoad) {
                            // datafield has it's own loader
                            $value = $fd->load($brick, $params);
                            if ($value === 0 || !empty($value)) {
                                $brick->setValue($key, $value);
                            }
                        }
                    }
                    if ($fd instanceof ResourcePersistenceAwareInterface) {
                        if (is_array($fd->getColumnType())) {
                            $multidata = [];
                            foreach (array_keys($fd->getColumnType()) as $fkey) {
                                $multidata[$key . '__' . $fkey] = $result[$key . '__' . $fkey];
                            }
                            $brick->setValue(
                                $key,
                                $fd->getDataFromResource($multidata, $object, $params)
                            );
                        } else {
                            $brick->setValue(
                                $key,
                                $fd->getDataFromResource($result[$key], $object, $params)
                            );
                        }
                    }
                }

                $setter = 'set' . ucfirst($type);

                if ($brick instanceof Model\Element\DirtyIndicatorInterface) {
                    $brick->markFieldDirty('_self', false);
                }

                $this->model->$setter($brick);

                $values[] = $brick;
            }
        }

        return $values;
    }

    /**
     * @param bool $saveMode true if called from save method
     */
    #[Override]
    public function delete(DataObject\Concrete $object, bool $saveMode = false): array
    {
        // this is to clean up also the inherited values

        /** @var DataObject\ClassDefinition\Data\Objectbricks $fieldDef */
        $fieldDef = $object->getClass()->getFieldDefinition($this->model->getFieldname());
        foreach ($fieldDef->getAllowedTypes() as $type) {
            if ($definition = DataObject\Objectbrick\Definition::getByKey($type)) {
                $tableName = $definition->getTableName($object->getClass(), true);
                $this->db->delete($tableName, ['id' => $object->getId()]);
            }
        }

        return [];
    }
}
