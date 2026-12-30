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

namespace OpenDxp\Model\DataObject\Localizedfield;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\ParameterType;
use Exception;
use OpenDxp\Db;
use OpenDxp\Db\Helper;
use OpenDxp\Logger;
use OpenDxp\Model;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\DataObject\ClassDefinition\Data\CalculatedValue;
use OpenDxp\Model\DataObject\ClassDefinition\Data\CustomResourcePersistingInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\LazyLoadingSupportInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\QueryResourcePersistenceAwareInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\ResourcePersistenceAwareInterface;
use OpenDxp\Tool;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\Localizedfield $model
 */
class Dao extends Model\Dao\AbstractDao
{
    use DataObject\ClassDefinition\Helper\Dao;
    use DataObject\Traits\CompositeIndexTrait;

    protected array $tableDefinitions = [];

    protected DataObject\Concrete\Dao\InheritanceHelper $inheritanceHelper;

    public function getTableName(): string
    {
        $context = $this->model->getContext();
        if ($context) {
            $containerType = $context['containerType'] ?? null;
            if ($containerType === 'fieldcollection') {
                $containerKey = $context['containerKey'];

                return 'object_collection_'.$containerKey.'_localized_'.$this->model->getClass()->getId();
            }

            if ($containerType === 'objectbrick') {
                $containerKey = $context['containerKey'];

                return 'object_brick_localized_'.$containerKey.'_'.$this->model->getClass()->getId();
            }
        }

        return 'object_localized_data_'.$this->model->getClass()->getId();
    }

    public function getQueryTableName(): string
    {
        $context = $this->model->getContext();
        if ($context) {
            $containerType = $context['containerType'] ?? null;
            if ($containerType === 'objectbrick') {
                $containerKey = $context['containerKey'];

                return 'object_brick_localized_query_'.$containerKey.'_'.$this->model->getClass()->getId();
            }
        }

        return 'object_localized_query_'.$this->model->getClass()->getId();
    }

    /**
     * @throws Exception
     */
    public function save(array $params = []): void
    {
        $context = $this->model->getContext();

        // if inside a field collection a delete is not necessary as the fieldcollection deletes all entries anyway
        // see OpenDxp\Model\DataObject\Fieldcollection\Dao::delete

        $forceUpdate = false;
        if (
            (isset($params['newParent']) && $params['newParent']) ||
            DataObject::isDirtyDetectionDisabled() ||
            $this->model->hasDirtyLanguages() ||
            $context['containerType'] === 'fieldcollection'
        ) {
            $forceUpdate = $this->delete(false, true);
        }

        $object = $this->model->getObject();
        $validLanguages = Tool::getValidLanguages();

        if (isset($context['containerType']) && $context['containerType'] === 'fieldcollection') {
            $containerKey = $context['containerKey'];
            $container = DataObject\Fieldcollection\Definition::getByKey($containerKey);
        } elseif (isset($context['containerType']) && $context['containerType'] === 'objectbrick') {
            $containerKey = $context['containerKey'];
            $container = DataObject\Objectbrick\Definition::getByKey($containerKey);
        } else {
            $container = $this->model->getClass();
        }

        if (!isset($params['owner'])) {
            throw new Exception('need owner from container implementation');
        }

        $this->model->_setOwner($params['owner']);
        $this->model->_setOwnerFieldname('localizedfields');
        $this->model->_setOwnerLanguage(null);

        /** @var DataObject\ClassDefinition\Data\Localizedfields $localizedfields */
        $localizedfields = $container->getFieldDefinition('localizedfields');
        $fieldDefinitions = $localizedfields->getFieldDefinitions(
            ['suppressEnrichment' => true]
        );

        /**
         * We temporary enable the runtime cache so we don't have to calculate the tree for each language
         * which is a great performance gain if you have a lot of languages
         */
        DataObject\Concrete\Dao\InheritanceHelper::setUseRuntimeCache(true);

        $ignoreLocalizedQueryFallback = \OpenDxp\Config::getSystemConfiguration('objects')['ignore_localized_query_fallback'];
        if (!$ignoreLocalizedQueryFallback) {
            $this->model->markLanguageAsDirtyByFallback();
        }

        $flag = DataObject\Localizedfield::getGetFallbackValues();

        if (!$ignoreLocalizedQueryFallback) {
            DataObject\Localizedfield::setGetFallbackValues(true);
        }

        foreach ($validLanguages as $language) {
            if (empty($params['newParent'])
                && !empty($params['isUpdate'])
                && !$this->model->isLanguageDirty($language)
                && !$forceUpdate
            ) {
                continue;
            }

            $inheritedValues = DataObject::doGetInheritedValues();

            try {
                DataObject::setGetInheritedValues(false);

                $insertData = [
                    'ooo_id' => $this->model->getObject()->getId(),
                    'language' => $language,
                ];

                if ($container instanceof DataObject\Objectbrick\Definition || $container instanceof DataObject\Fieldcollection\Definition) {
                    $insertData['fieldname'] = $context['fieldname'];
                    $insertData['index'] = $context['index'] ?? 0;
                }

                foreach ($fieldDefinitions as $fieldName => $fd) {
                    if ($fd instanceof CustomResourcePersistingInterface) {
                        // for fieldtypes which have their own save algorithm eg. relational data types, ...
                        $context = $this->model->getContext() ?: [];
                        if (isset($context['containerType']) && ($context['containerType'] === 'fieldcollection' || $context['containerType'] === 'objectbrick')) {
                            $context['subContainerType'] = 'localizedfield';
                        }

                        $isUpdate = isset($params['isUpdate']) && $params['isUpdate'];
                        $childParams = $this->getFieldDefinitionParams($fieldName, $language, ['isUpdate' => $isUpdate, 'context' => $context]);

                        if ($fd instanceof DataObject\ClassDefinition\Data\Relations\AbstractRelations) {
                            $saveLocalizedRelations = $forceUpdate || ($params['saveRelationalData']['saveLocalizedRelations'] ?? false);
                            if (($saveLocalizedRelations && $container instanceof DataObject\Fieldcollection\Definition)
                                || (((!$container instanceof DataObject\Fieldcollection\Definition || $container instanceof DataObject\Objectbrick\Definition)
                                        && $this->model->isLanguageDirty($language))
                                    || $saveLocalizedRelations)) {
                                if ($saveLocalizedRelations) {
                                    $childParams['forceSave'] = true;
                                }
                                $fd->save($this->model, $childParams);
                            }
                        } else {
                            $fd->save($this->model, $childParams);
                        }
                    }
                    if ($fd instanceof ResourcePersistenceAwareInterface) {
                        if (is_array($fd->getColumnType())) {
                            $fieldDefinitionParams = $this->getFieldDefinitionParams($fieldName, $language, ['isUpdate' => ($params['isUpdate'] ?? false)]);
                            $insertDataArray = $fd->getDataForResource(
                                $this->model->getLocalizedValue($fieldName, $language, true),
                                $object,
                                $fieldDefinitionParams
                            );
                            $insertData = [...$insertData, ...$insertDataArray];
                            $this->model->setLocalizedValue($fieldName, $fd->getDataFromResource($insertDataArray, $object, $fieldDefinitionParams), $language, false);
                        } else {
                            $isUpdate = $params['isUpdate'] ?? false;
                            if ($context['containerType'] === 'fieldcollection') {
                                $isUpdate = $this->model->getDirtyLanguages() === null;
                            }
                            $fieldDefinitionParams = $this->getFieldDefinitionParams(
                                $fieldName,
                                $language,
                                ['isUpdate' => $isUpdate]
                            );
                            $insertData[$fd->getName()] = $fd->getDataForResource(
                                $this->model->getLocalizedValue($fieldName, $language, true),
                                $object,
                                $fieldDefinitionParams
                            );
                            $this->model->setLocalizedValue($fieldName, $fd->getDataFromResource($insertData[$fd->getName()], $object, $fieldDefinitionParams), $language, false);
                        }
                    }
                }

                $storeTable = $this->getTableName();
                $queryTable = $this->getQueryTableName().'_'.$language;

                try {
                    if ((isset($params['newParent']) && $params['newParent']) || !isset($params['isUpdate']) || !$params['isUpdate'] || $this->model->isLanguageDirty(
                        $language
                    )) {
                        $affectedRows = Helper::upsert($this->db, $storeTable, $insertData, $this->getPrimaryKey($storeTable));

                        // The update of the upsert finds no row if a unique value of another object refused the insert.
                        // Inserting again throws that conflict.
                        if ((int) $affectedRows === 0 && !$this->hasStoreRow($storeTable, $insertData)) {
                            $this->db->insert($storeTable, Helper::quoteDataIdentifiers($this->db, $insertData));
                        }
                    }
                } catch (TableNotFoundException) {
                    // if the table doesn't exist -> create it! deferred creation for object bricks ...
                    $this->createMissingTable();
                }

                if ($container instanceof DataObject\ClassDefinition || $container instanceof DataObject\Objectbrick\Definition) {
                    // query table
                    $data = [];
                    $data['ooo_id'] = $this->model->getObject()->getId();
                    $data['language'] = $language;

                    $this->inheritanceHelper = new DataObject\Concrete\Dao\InheritanceHelper(
                        $object->getClassId(),
                        'ooo_id',
                        $storeTable,
                        $queryTable
                    );
                    $this->inheritanceHelper->resetFieldsToCheck();
                    // get fields which shouldn't be updated
                    $untouchable = [];

                    // @TODO: currently we do not support lazyloading in localized fields

                    $inheritanceEnabled = $object->getClass()->getAllowInherit();
                    $oldData = null;
                    $parentData = null;
                    if ($inheritanceEnabled) {
                        $sql = 'SELECT * FROM ' . $queryTable . ' WHERE ooo_id = ? AND language = ?';

                        try {
                            $oldData = $this->db->fetchAssociative($sql, [$object->getId(), $language]);
                        } catch (TableNotFoundException) {
                            $this->createMissingTable();
                        }

                        // get the next suitable parent for inheritance
                        $parentForInheritance = $object->getNextParentForInheritance();
                        if ($parentForInheritance) {
                            // we don't use the getter (built in functionality to get inherited values) because we need to avoid race conditions
                            // we cannot DataObject\AbstractObject::setGetInheritedValues(true); and then $this->model->getLocalizedValue($key, $language)
                            // so we select the data from the parent object using FOR UPDATE, which causes a lock on this row
                            // so the data of the parent cannot be changed while this transaction is on progress
                            $parentData = $this->db->fetchAssociative(
                                sprintf('SELECT * FROM %s WHERE ooo_id = ? AND language = ? FOR UPDATE', $queryTable),
                                [$parentForInheritance->getId(), $language]
                            );
                        }
                    }

                    foreach ($fieldDefinitions as $fd) {
                        if ($fd instanceof QueryResourcePersistenceAwareInterface) {
                            $key = $fd->getName();

                            // exclude untouchables if value is not an array - this means data has not been loaded
                            if (!in_array($key, $untouchable)) {
                                $localizedValue = $this->model->getLocalizedValue($key, $language, $ignoreLocalizedQueryFallback);
                                $insertData = $fd->getDataForQueryResource(
                                    $localizedValue,
                                    $object,
                                    $this->getFieldDefinitionParams($key, $language)
                                );
                                $isEmpty = $fd->isEmpty($localizedValue);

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

                                if ($inheritanceEnabled && !$fd instanceof CalculatedValue) {
                                    //get changed fields for inheritance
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
                                                $this->inheritanceHelper->addRelationToCheck(
                                                    $key,
                                                    $fd,
                                                    array_keys($insertData)
                                                );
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
                            } else {
                                Logger::debug(
                                    'Excluding untouchable query value for object [ '.$this->model->getObjectId() ." ]  key [ $key ] because it has not been loaded"
                                );
                            }
                        }
                    }

                    $queryTable = $this->getQueryTableName().'_'.$language;

                    try {
                        Helper::insertOrUpdateByPrimaryKey($this->db, $queryTable, $data);
                    } catch (TableNotFoundException) {
                        $this->createMissingTable();
                    }

                    if ($inheritanceEnabled) {
                        $context = $params['context'] ?? [];
                        if ($context['containerType'] === 'objectbrick') {
                            $inheritanceRelationContext = [
                                'ownertype' => 'localizedfield',
                                'ownername' => '/objectbrick~' . $context['fieldname'] . '/' . $context['containerKey'] . '/localizedfield~localizedfield',
                            ];
                        } else {
                            $inheritanceRelationContext = [
                                'ownertype' => 'localizedfield',
                                'ownername' => 'localizedfield',
                            ];
                        }
                        $this->inheritanceHelper->doUpdate($object->getId(), true, [
                            'language' => $language,
                            'inheritanceRelationContext' => $inheritanceRelationContext,
                        ]);
                    }
                    $this->inheritanceHelper->resetFieldsToCheck();
                }
            } finally {
                DataObject::setGetInheritedValues($inheritedValues);
            }
        } // foreach language

        if (!$ignoreLocalizedQueryFallback) {
            DataObject\Localizedfield::setGetFallbackValues($flag);
        }
        DataObject\Concrete\Dao\InheritanceHelper::setUseRuntimeCache(false);
        DataObject\Concrete\Dao\InheritanceHelper::clearRuntimeCache();
    }

    /**
     * Creates the missing table of a new language, so it can be added without saving all classes with localized fields.
     *
     * @throws LanguageTableDoesNotExistException gets caught in AbstractObject::save(), which then repeats the transaction
     */
    private function createMissingTable(): never
    {
        // roll back all modifications first, because otherwise the following DDL would implicitly commit them
        try {
            $this->db->rollBack();
        } catch (Exception $er) {
            // PDO adapter throws exceptions if rollback fails
            Logger::info((string) $er);
        }

        $this->createUpdateTable();

        throw new LanguageTableDoesNotExistException('missing table created, start next run ... ;-)');
    }

    /**
     * Reads with a lock, because a plain read misses a row that was committed after the transaction started.
     *
     * @param array<string, mixed> $data
     */
    private function hasStoreRow(string $storeTable, array $data): bool
    {
        $query = $this->db->createQueryBuilder()->select('1')->from($storeTable)->forUpdate();
        foreach ($this->getPrimaryKey($storeTable) as $column) {
            $parameter = $query->createPositionalParameter($data[$column]);
            $query->andWhere($this->db->quoteIdentifier($column) . ' = ' . $parameter);
        }

        return $query->executeQuery()->fetchOne() !== false;
    }

    /**
     * @return bool force update
     */
    public function delete(bool $deleteQuery = true, bool $isUpdate = true): bool
    {
        if ($isUpdate && !DataObject::isDirtyDetectionDisabled() && !$this->model->hasDirtyFields()) {
            return false;
        }
        $object = $this->model->getObject();
        $context = $this->model->getContext();
        $container = null;

        try {
            if (isset($context['containerType']) && ($context['containerType'] === 'fieldcollection' || $context['containerType'] === 'objectbrick')) {
                $containerKey = $context['containerKey'];
                if ($context['containerType'] === 'fieldcollection') {
                    $container = DataObject\Fieldcollection\Definition::getByKey($containerKey);
                } else {
                    $container = DataObject\Objectbrick\Definition::getByKey($containerKey);
                }
            } else {
                $container = $object->getClass();
            }
            if ($deleteQuery) {
                $id = $object->getId();
                $tablename = $this->getTableName();
                if (isset($context['containerType']) && $context['containerType'] === 'objectbrick') {
                    $this->db->delete($tablename, ['ooo_id' => $id, 'fieldname' => $context['fieldname']]);
                } else {
                    $this->db->delete($tablename, ['ooo_id' => $id]);
                }

                if (!$container instanceof DataObject\Fieldcollection\Definition || $container instanceof DataObject\Objectbrick\Definition) {
                    $validLanguages = Tool::getValidLanguages();
                    foreach ($validLanguages as $language) {
                        $queryTable = $this->getQueryTableName().'_'.$language;
                        $this->db->delete($queryTable, ['ooo_id' => $id]);
                    }
                }
            }

            /** @var DataObject\ClassDefinition\Data\Localizedfields $fieldDefinition */
            $fieldDefinition = $container->getFieldDefinition('localizedfields', ['suppressEnrichment' => true]);
            $childDefinitions = $fieldDefinition->getFieldDefinitions(['suppressEnrichment' => true]);

            foreach ($childDefinitions as $fd) {
                if ($fd instanceof CustomResourcePersistingInterface) {
                    $params = [
                        'context' => $this->model->getContext() ?: [],
                        'isUpdate' => $isUpdate,
                    ];
                    if (isset($params['context']['containerType']) && ($params['context']['containerType'] === 'fieldcollection' || $params['context']['containerType'] === 'objectbrick')) {
                        $params['context']['subContainerType'] = 'localizedfield';
                    }

                    $fd->delete($object, $params);
                }
            }
        } catch (Exception $e) {
            Logger::error((string) $e);

            if ($isUpdate && $e instanceof TableNotFoundException) {
                try {
                    $this->db->rollBack();
                } catch (Exception $er) {
                    // PDO adapter throws exceptions if rollback fails
                    Logger::info((string) $er);
                }

                $this->createUpdateTable();

                // throw exception which gets caught in AbstractObject::save() -> retry saving
                throw new LanguageTableDoesNotExistException('missing table created, start next run ... ;-)');
            }
        }

        // remove relations
        $ignoreLocalizedQueryFallback = \OpenDxp\Config::getSystemConfiguration('objects')['ignore_localized_query_fallback'];
        if (!$ignoreLocalizedQueryFallback) {
            $this->model->markLanguageAsDirtyByFallback();
        }

        if (!DataObject::isDirtyDetectionDisabled() && !$this->model->hasDirtyFields()) {
            return false;
        }

        $db = Db::get();
        $dirtyLanguageCondition = null;

        if ($this->model->allLanguagesAreDirty() ||
            ($container instanceof DataObject\Fieldcollection\Definition)
        ) {
            $dirtyLanguageCondition = '';
        } elseif ($this->model->hasDirtyLanguages()) {
            $languageList = [];
            if (is_array($this->model->getDirtyLanguages())) {
                foreach ($this->model->getDirtyLanguages() as $language => $flag) {
                    if ($flag) {
                        $languageList[] = $db->quote($language);
                    }
                }
            }

            $dirtyLanguageCondition = ' AND position IN('.implode(',', $languageList).')';
        }

        if ($container instanceof DataObject\Fieldcollection\Definition) {
            $objectId = $object->getId();
            $index = $context['index'] ?? $context['containerKey'] ?? null;
            $containerName = $context['fieldname'];
            if (!$context['containerType']) {
                throw new Exception('no container type set');
            }

            $sqlParams = [$objectId, '/' . $context['containerType'] . '~' . $containerName . '/' . $index . '/%'];
            $sql = 'src_id = ? AND ownertype = "localizedfield" AND ownername LIKE ?' . $dirtyLanguageCondition;

            if ($deleteQuery || $context['containerType'] === 'fieldcollection') {
                // Fieldcollection don't support delta updates, so we delete the relations and insert them later again
                $this->db->executeStatement(sprintf('DELETE FROM object_relations_%s WHERE %s', $object->getClassId(), $sql), $sqlParams);
            }

            return true;
        }

        if ($deleteQuery || $context['containerType'] === 'fieldcollection') {
            // Fieldcollection don't support delta updates, so we delete the relations and insert them later again
            $sql = 'ownertype = "localizedfield" AND ownername = "localizedfield" and src_id = '.$this->model->getObject(
            )->getId().$dirtyLanguageCondition;
            $this->db->executeStatement(
                sprintf('DELETE FROM object_relations_%s WHERE %s', $this->model->getObject()->getClassId(), $sql)
            );
        }

        return false;
    }

    public function load(DataObject\Fieldcollection\Data\AbstractData|DataObject\Objectbrick\Data\AbstractData|DataObject\Concrete $object, array $params = []): void
    {
        $validLanguages = Tool::getValidLanguages();

        $context = $this->model->getContext();
        if (isset($context['containerType']) && $context['containerType'] === 'fieldcollection') {
            $containerKey = $context['containerKey'];
            $index = $context['index'];
            $fieldname = $context['fieldname'];

            $container = DataObject\Fieldcollection\Definition::getByKey($containerKey);

            $data = $this->db->fetchAllAssociative(
                sprintf('SELECT * FROM %s WHERE ooo_id = ? AND language IN (?) AND `fieldname` = ? AND `index` = ?', $this->getTableName()),
                [$this->model->getObject()->getId(), $validLanguages, $fieldname, $index],
                [ParameterType::INTEGER, ArrayParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER]
            );
        } elseif (isset($context['containerType']) && $context['containerType'] === 'objectbrick') {
            $containerKey = $context['containerKey'];
            $container = DataObject\Objectbrick\Definition::getByKey($containerKey);
            $fieldname = $context['fieldname'];

            $data = $this->db->fetchAllAssociative(
                sprintf('SELECT * FROM %s WHERE ooo_id = ? AND language IN (?) AND `fieldname` = ?', $this->getTableName()),
                [$this->model->getObject()->getId(), $validLanguages, $fieldname],
                [ParameterType::INTEGER, ArrayParameterType::STRING, ParameterType::STRING]
            );
        } else {
            $object->__objectAwareFields['localizedfields'] = true;
            $container = $this->model->getClass();
            $data = $this->db->fetchAllAssociative(
                sprintf('SELECT * FROM %s WHERE ooo_id = ? AND language IN (?)', $this->getTableName()),
                [$this->model->getObject()->getId(), $validLanguages],
                [ParameterType::INTEGER, ArrayParameterType::STRING]
            );
        }

        if (!isset($params['owner'])) {
            throw new Exception('need owner from container implementation');
        }

        $this->model->_setOwner($params['owner']);
        $this->model->_setOwnerFieldname('localizedfields');
        $this->model->_setOwnerLanguage(null);

        foreach ($data as $row) {
            /** @var DataObject\ClassDefinition\Data\Localizedfields $localizedfields */
            $localizedfields = $container->getFieldDefinition('localizedfields');
            foreach ($localizedfields->getFieldDefinitions(
                ['object' => $object, 'suppressEnrichment' => true]
            ) as $key => $fd) {
                if ($fd instanceof CustomResourcePersistingInterface) {
                    // datafield has it's own loader
                    $params['language'] = $row['language'];
                    $params['object'] = $object;
                    if (!isset($params['context'])) {
                        $params['context'] = [];
                    }
                    $params['context']['object'] = $object;

                    if (
                        $fd instanceof LazyLoadingSupportInterface &&
                        $fd->getLazyLoading()
                    ) {
                        $lazyKey = $fd->getName() . DataObject\LazyLoadedFieldsInterface::LAZY_KEY_SEPARATOR . $row['language'];
                    } else {
                        $value = $fd->load($this->model, $params);
                        if ($value === 0 || !empty($value)) {
                            $this->model->setLocalizedValue($key, $value, $row['language'], false);
                        }
                    }
                }
                if ($fd instanceof ResourcePersistenceAwareInterface) {
                    if (is_array($fd->getColumnType())) {
                        $multidata = [];
                        foreach (array_keys($fd->getColumnType()) as $fkey) {
                            $multidata[$key.'__'.$fkey] = $row[$key.'__'.$fkey];
                        }
                        $value = $fd->getDataFromResource($multidata, null, $this->getFieldDefinitionParams($key, $row['language']));
                        $this->model->setLocalizedValue($key, $value, $row['language'], false);
                    } else {
                        $value = $fd->getDataFromResource($row[$key], null, $this->getFieldDefinitionParams($key, $row['language']));
                        $this->model->setLocalizedValue($key, $value, $row['language'], false);
                    }
                }
            }
        }
    }

    public function createLocalizedViews(): void
    {
        $languages = Tool::getValidLanguages();
        $defaultTable = 'object_query_'.$this->model->getClass()->getId();

        $db = $this->db;

        /**
         * macro for creating ifnull statement
         *
         * @param string $field
         * @param array $languages
         *
         * @return string
         */
        $getFallbackValue = function (string $field, array $languages) use (&$getFallbackValue, $db) {
            // init
            $lang = array_shift($languages);

            // get fallback for current language
            $fallback = count($languages) > 0
                ? $getFallbackValue($field, $languages)
                : 'null';

            // create query
            $sql = sprintf(
                'IF(`%s`.`%s` IS NULL OR STRCMP(`%s`.`%s`, "") = 0, %s, `%s`.`%s`)',
                $lang,
                $field,
                $lang,
                $field,
                $fallback,
                $lang,
                $field
            );

            return $fallback !== 'null'
                ? $sql
                : $db->quoteIdentifier($lang).'.'.$db->quoteIdentifier($field);
        };

        foreach ($languages as $language) {
            try {
                $tablename = $this->getQueryTableName().'_'.$language;

                // get available columns
                $viewColumns = [...$this->db->fetchAllAssociative(sprintf('SHOW COLUMNS FROM `%s`', $defaultTable)), ...$this->db->fetchAllAssociative('SHOW COLUMNS FROM `objects`')];
                $localizedColumns = $this->db->fetchAllAssociative(sprintf('SHOW COLUMNS FROM `%s`', $tablename));

                // get view fields
                $viewFields = [];
                foreach ($viewColumns as $row) {
                    $viewFields[] = $this->db->quoteIdentifier($row['Field']);
                }

                // create fallback select
                $localizedFields = [];
                $fallbackLanguages = array_unique(Tool::getFallbackLanguagesFor($language));
                array_unshift($fallbackLanguages, $language);
                foreach ($localizedColumns as $row) {
                    if ($row['Field'] === 'language' || $row['Field'] === 'ooo_id') {
                        $localizedFields[] = $db->quoteIdentifier($language).'.'.$db->quoteIdentifier($row['Field']);
                    } else {
                        $localizedFields[] = $getFallbackValue($row['Field'], $fallbackLanguages).sprintf(
                            ' as "%s"',
                            $row['Field']
                        );
                    }
                }

                // create view select fields
                $selectViewFields = implode(',', [...$viewFields, ...$localizedFields]);

                // create view
                $viewQuery = <<<QUERY
CREATE OR REPLACE VIEW `object_localized_{$this->model->getClass()->getId()}_{$language}` AS

SELECT {$selectViewFields}
FROM `{$defaultTable}`
    JOIN `objects`
        ON (`objects`.`id` = `{$defaultTable}`.`oo_id`)
QUERY;

                // join fallback languages
                foreach ($fallbackLanguages as $lang) {
                    $viewQuery .= <<<QUERY
LEFT JOIN {$this->getQueryTableName()}_{$lang} as `{$lang}`
    ON( 1
        AND {$defaultTable}.oo_id = {$lang}.ooo_id
    )
QUERY;
                }

                // execute
                $this->db->executeQuery($viewQuery);
            } catch (Exception $e) {
                Logger::error((string) $e);
            }
        }
    }

    /**
     * @throws Exception
     */
    public function createUpdateTable(array $params = []): void
    {
        $table = $this->getTableName();

        $context = $this->model->getContext();
        if (isset($context['containerType']) && ($context['containerType'] === 'fieldcollection' || $context['containerType'] === 'objectbrick')) {
            $this->db->executeQuery(sprintf(
                "CREATE TABLE IF NOT EXISTS `%s` (
              `ooo_id` int(11) UNSIGNED NOT NULL default '0',
              `index` INT(11) NOT NULL DEFAULT '0',
              `fieldname` VARCHAR(190) NOT NULL DEFAULT '',
              `language` varchar(10) NOT NULL DEFAULT '',
              PRIMARY KEY (`ooo_id`, `language`, `index`, `fieldname`),
              INDEX `index` (`index`),
              INDEX `fieldname` (`fieldname`),
              INDEX `language` (`language`),
              CONSTRAINT `%s` FOREIGN KEY (`ooo_id`) REFERENCES objects (`id`) ON DELETE CASCADE
            ) DEFAULT CHARSET=utf8mb4;",
                $table,
                self::getForeignKeyName($table, 'ooo_id')
            ));
        } else {
            $this->db->executeQuery(sprintf(
                "CREATE TABLE IF NOT EXISTS `%s` (
              `ooo_id` int(11) UNSIGNED NOT NULL default '0',
              `language` varchar(10) NOT NULL DEFAULT '',
              PRIMARY KEY (`ooo_id`,`language`),
              INDEX `language` (`language`),
              CONSTRAINT `%s` FOREIGN KEY (`ooo_id`) REFERENCES objects (`id`) ON DELETE CASCADE
            ) DEFAULT CHARSET=utf8mb4;",
                $table,
                self::getForeignKeyName($table, 'ooo_id')
            ));
        }

        $this->handleEncryption($this->model->getClass(), [$table]);

        $existingColumns = $this->getValidTableColumns($table, false); // no caching of table definition
        $columnsToRemove = $existingColumns;

        DataObject\ClassDefinition\Service::updateTableDefinitions($this->tableDefinitions, ([$table]));

        if (isset($context['containerType']) && ($context['containerType'] === 'fieldcollection' || $context['containerType'] === 'objectbrick')) {
            $protectedColumns = ['ooo_id', 'language', 'index', 'fieldname'];
            $containerKey = $context['containerKey'];
            if ($context['containerType'] === 'fieldcollection') {
                $container = DataObject\Fieldcollection\Definition::getByKey($containerKey);
            } else {
                $container = DataObject\Objectbrick\Definition::getByKey($containerKey);
            }
        } else {
            $protectedColumns = ['ooo_id', 'language'];
            $container = $this->model->getClass();
        }

        $localizedFieldDefinition = $container->getFieldDefinition('localizedfields', ['suppressEnrichment' => true]);
        if ($localizedFieldDefinition instanceof DataObject\ClassDefinition\Data\Localizedfields) {
            foreach ($localizedFieldDefinition->getFieldDefinitions(['suppressEnrichment' => true]) as $value) {
                if (!$value instanceof ResourcePersistenceAwareInterface) {
                    continue;
                }
                if (!$value->getColumnType()) {
                    continue;
                }
                $key = $value->getName();
                if (is_array($value->getColumnType())) {
                    // if a datafield requires more than one column
                    foreach ($value->getColumnType() as $fkey => $fvalue) {
                        $this->addModifyColumn($table, $key . '__' . $fkey, $fvalue, '', 'NULL');
                        $protectedColumns[] = $key . '__' . $fkey;
                    }
                } else {
                    $this->addModifyColumn($table, $key, $value->getColumnType(), '', 'NULL');
                    $protectedColumns[] = $key;
                }
                $this->addIndexToField($value, $table, 'getColumnType', true, true);
            }
        }

        $this->removeIndices($table, $columnsToRemove, $protectedColumns);
        $this->removeUnusedColumns($table, $columnsToRemove, $protectedColumns);

        $validLanguages = Tool::getValidLanguages();

        if ($container instanceof DataObject\ClassDefinition || $container instanceof DataObject\Objectbrick\Definition) {
            foreach ($validLanguages as &$language) {
                $queryTable = $this->getQueryTableName();
                $queryTable .= '_'.$language;

                $this->db->executeQuery(sprintf(
                    "CREATE TABLE IF NOT EXISTS `%s` (
                      `ooo_id` int(11) UNSIGNED NOT NULL default '0',
                      `language` varchar(10) NOT NULL DEFAULT '',
                      PRIMARY KEY (`ooo_id`,`language`),
                      INDEX `language` (`language`),
                      CONSTRAINT `%s` FOREIGN KEY (`ooo_id`) REFERENCES objects (`id`) ON DELETE CASCADE
                    ) DEFAULT CHARSET=utf8mb4;",
                    $queryTable,
                    self::getForeignKeyName($queryTable, 'ooo_id')
                ));

                $this->handleEncryption($this->model->getClass(), [$queryTable]);

                // create object table if not exists
                $protectedColumns = ['ooo_id', 'language'];

                $existingColumns = $this->getValidTableColumns($queryTable, false); // no caching of table definition
                $columnsToRemove = $existingColumns;

                DataObject\ClassDefinition\Service::updateTableDefinitions($this->tableDefinitions, [$queryTable]);

                $fieldDefinitions = [];
                if ($container instanceof DataObject\Objectbrick\Definition) {
                    $containerKey = $context['containerKey'];
                    $container = DataObject\Objectbrick\Definition::getByKey($containerKey);

                    $localizedfields = $container->getFieldDefinition('localizedfields', ['suppressEnrichment' => true]);
                    if ($localizedfields instanceof DataObject\ClassDefinition\Data\Localizedfields) {
                        $fieldDefinitions = $localizedfields->getFieldDefinitions(['suppressEnrichment' => true]);
                    }
                } else {
                    $localizedfields = $this->model->getClass()->getFieldDefinition('localizedfields', ['suppressEnrichment' => true]);

                    if ($localizedfields instanceof DataObject\ClassDefinition\Data\Localizedfields) {
                        $fieldDefinitions = $localizedfields->getFieldDefinitions(['suppressEnrichment' => true]);
                    }
                }

                // add non existing columns in the table
                foreach ($fieldDefinitions as $value) {
                    if ($value instanceof DataObject\ClassDefinition\Data\QueryResourcePersistenceAwareInterface) {
                        $key = $value->getName();

                        // if a datafield requires more than one column in the query table
                        if (is_array($value->getQueryColumnType())) {
                            foreach ($value->getQueryColumnType() as $fkey => $fvalue) {
                                $this->addModifyColumn($queryTable, $key.'__'.$fkey, $fvalue, '', 'NULL');
                                $protectedColumns[] = $key.'__'.$fkey;
                            }
                        } elseif ($value->getQueryColumnType()) {
                            $this->addModifyColumn($queryTable, $key, $value->getQueryColumnType(), '', 'NULL');
                            $protectedColumns[] = $key;
                        }

                        // add indices
                        $this->addIndexToField($value, $queryTable, 'getQueryColumnType');
                    }
                }

                // remove unused columns in the table
                $this->removeUnusedColumns($queryTable, $columnsToRemove, $protectedColumns);

                if ($container instanceof DataObject\ClassDefinition) {
                    $this->updateCompositeIndices($queryTable, 'localized_query', $this->model->getClass()->getCompositeIndices());
                }
            }
        }

        if ($container instanceof DataObject\ClassDefinition) {
            $this->updateCompositeIndices($table, 'localized_store', $this->model->getClass()->getCompositeIndices());
            $this->createLocalizedViews();
        }

        $this->tableDefinitions = [];
    }

    public function getFieldDefinitionParams(string $fieldname, string $language, array $extraParams = []): array
    {
        return ['owner' => $this->model, 'fieldname' => $fieldname, 'language' => $language, ...$extraParams];
    }
}
