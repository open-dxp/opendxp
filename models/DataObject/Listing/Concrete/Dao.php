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

namespace OpenDxp\Model\DataObject\Listing\Concrete;

use Doctrine\DBAL\Query\QueryBuilder as DoctrineQueryBuilder;
use Exception;
use OpenDxp;
use OpenDxp\Localization\LocaleServiceInterface;
use OpenDxp\Model;
use OpenDxp\Model\DataObject;
use OpenDxp\Tool;
use Override;
use Throwable;

/**
 * @internal
 *
 * @property \OpenDxp\Model\DataObject\Listing\Concrete $model
 */
class Dao extends Model\DataObject\Listing\Dao
{
    protected bool $firstException = true;

    private ?string $tableName = null;

    protected int $totalCount = 0;

    /**
     * @return int[]
     *
     * @throws Exception
     */
    #[Override]
    public function loadIdList(): array
    {
        try {
            return parent::loadIdList();
        } catch (Exception $e) {
            return $this->exceptionHandler($e);
        }
    }

    /**
     * @return int[]
     *
     * @throws Exception
     */
    protected function exceptionHandler(Throwable $e): array
    {
        // create view if it doesn't exist already // HACK
        $pdoMySQL = preg_match('/Base table or view not found/', $e->getMessage());
        $Mysqli = preg_match("/Table (.*) doesn't exist/", $e->getMessage());

        if (($Mysqli || $pdoMySQL) && $this->firstException) {
            $this->firstException = false;

            $localizedFields = new DataObject\Localizedfield();
            $localizedFields->setClass(DataObject\ClassDefinition::getById($this->model->getClassId()));
            $localizedFields->createUpdateTable();

            return $this->loadIdList();
        }

        throw $e;
    }

    /**
     * @throws Exception
     */
    public function getLocalizedBrickLanguage(): ?string
    {
        $language = null;

        // check for a localized field and if they should be used for this list

        if ($this->model->getLocale() && Tool::isValidLanguage((string)$this->model->getLocale())) {
            $language = (string)$this->model->getLocale();
        }

        if (!$language) {
            $locale = OpenDxp::getContainer()->get(LocaleServiceInterface::class)->findLocale();
            if (Tool::isValidLanguage((string)$locale)) {
                $language = (string)$locale;
            }
        }

        if (!$language) {
            return Tool::getDefaultLanguage();
        }

        return $language;
    }

    /**
     * @throws Exception
     */
    #[Override]
    public function getTableName(): string
    {
        if (empty($this->tableName)) {
            // default
            $this->tableName = 'object_' . $this->model->getClassId();

            if (!$this->model->getIgnoreLocalizedFields()) {
                $language = null;
                // check for a localized field and if they should be used for this list
                if (property_exists('\\OpenDxp\\Model\\DataObject\\' . ucfirst($this->model->getClassName()), 'localizedfields')) {
                    if ($this->model->getLocale()) {
                        if (Tool::isValidLanguage((string)$this->model->getLocale())) {
                            $language = (string)$this->model->getLocale();
                        }
                        if (!$language && DataObject\Localizedfield::isStrictMode()) {
                            throw new Exception('could not resolve locale: ' . $this->model->getLocale());
                        }
                    }

                    if (!$language) {
                        $locale = OpenDxp::getContainer()->get(LocaleServiceInterface::class)->findLocale();
                        if (Tool::isValidLanguage((string)$locale)) {
                            $language = (string)$locale;
                        }
                    }

                    if (!$language) {
                        $language = Tool::getDefaultLanguage();
                    }

                    if (!$language) {
                        throw new Exception('No valid language/locale set. Use $list->setLocale() to add a language to the listing, or register a global locale');
                    }
                    $this->tableName = 'object_localized_' . $this->model->getClassId() . '_' . $language;
                }
            }
        }

        return $this->tableName;
    }

    /**
     * @return $this
     *
     * @throws Exception
     */
    #[Override]
    protected function applyJoins(DoctrineQueryBuilder $queryBuilder): static
    {
        // add fielcollection's
        $fieldCollections = $this->model->getFieldCollections();
        if (!empty($fieldCollections)) {
            foreach ($fieldCollections as $fc) {
                // join info
                $table = 'object_collection_' . $fc['type'] . '_' . $this->model->getClassId();
                $name = $fc['type'];
                if (!empty($fc['fieldname'])) {
                    $name .= '~' . $fc['fieldname'];
                }

                // set join condition
                $condition = <<<CONDITION
1
 AND {$this->db->quoteIdentifier($name)}.id = {$this->db->quoteIdentifier($this->getTableName())}.id
CONDITION;

                if (!empty($fc['fieldname'])) {
                    $condition .= <<<CONDITION
 AND {$this->db->quoteIdentifier($name)}.fieldname = {$this->db->quote($fc['fieldname'])}
CONDITION;
                }

                // add join
                $queryBuilder->leftJoin($this->getTableName(), $table, $this->db->quoteIdentifier($name), $condition);
            }
        }

        // add brick's
        $objectbricks = $this->model->getObjectbricks();
        if (!empty($objectbricks)) {
            foreach ($objectbricks as $ob) {
                $brickDefinition = DataObject\Objectbrick\Definition::getByKey($ob);
                if (!$brickDefinition instanceof DataObject\Objectbrick\Definition) {
                    continue;
                }

                // join info
                $table = 'object_brick_query_' . $ob . '_' . $this->model->getClassId();
                $name = $ob;

                // With the whole primary key in the condition the database skips the join if nothing uses it.
                $brickFields = $this->getBrickFields($ob);
                $fieldCondition = count($brickFields) === 1
                    ? "\nAND {$this->db->quoteIdentifier($name)}.fieldname = {$this->db->quote($brickFields[0])}"
                    : '';

                // add join
                $queryBuilder->leftJoin($this->getTableName(), $table, $this->db->quoteIdentifier($name),
                    <<<CONDITION
1
AND {$this->db->quoteIdentifier($name)}.id = {$this->db->quoteIdentifier($this->getTableName())}.id{$fieldCondition}
CONDITION
                );

                if ($brickDefinition->getFieldDefinition('localizedfields')) {
                    $langugage = $this->getLocalizedBrickLanguage();
                    //TODO wrong pattern
                    $localizedTable = 'object_brick_localized_query_' . $ob . '_' . $this->model->getClassId() . '_' . $langugage;
                    $name = $ob . '_localized';

                    // add join
                    $queryBuilder->leftJoin($this->getTableName(), $localizedTable, $this->db->quoteIdentifier($name),
                        <<<CONDITION
1
AND {$this->db->quoteIdentifier($name)}.ooo_id = {$this->db->quoteIdentifier($this->getTableName())}.id
AND {$this->db->quoteIdentifier($name)}.language = {$this->db->quote($langugage)}
CONDITION
                    );
                }
            }
        }

        return $this;
    }

    /**
     * @return string[] the names of the fields that allow the brick
     */
    private function getBrickFields(string $brickType): array
    {
        $fields = [];
        $class = DataObject\ClassDefinition::getById($this->model->getClassId());
        foreach ($class?->getFieldDefinitions(['suppressEnrichment' => true]) ?? [] as $name => $field) {
            if ($field instanceof DataObject\ClassDefinition\Data\Objectbricks && in_array($brickType, $field->getAllowedTypes(), true)) {
                $fields[] = $name;
            }
        }

        return $fields;
    }
}
