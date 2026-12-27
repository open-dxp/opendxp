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

namespace OpenDxp\Model\Dependency;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Exception;
use OpenDxp;
use OpenDxp\Db\Helper;
use OpenDxp\Logger;
use OpenDxp\Messenger\SanityCheckMessage;
use OpenDxp\Model;
use OpenDxp\Model\Element;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

/**
 * @internal
 *
 * @property \OpenDxp\Model\Dependency $model
 */
class Dao extends Model\Dao\AbstractDao
{
    /**
     * Loads the relations for the given sourceId and type
     */
    public function getBySourceId(?int $id = null, ?string $type = null): void
    {
        if ($id && $type) {
            $this->model->setSourceId($id);
            $this->model->setSourceType($type);
        }

        // requires
        $data = $this->db->fetchAllAssociative('SELECT dependencies.targetid,dependencies.targettype
            FROM dependencies
            LEFT JOIN objects ON dependencies.targettype="object" AND dependencies.targetid=objects.id
            LEFT JOIN assets ON dependencies.targettype="asset" AND dependencies.targetid=assets.id
            LEFT JOIN documents ON dependencies.targettype="document" AND dependencies.targetid=documents.id
            WHERE dependencies.sourceid = ? AND dependencies.sourcetype = ?
                AND (objects.id IS NOT NULL OR assets.id IS NOT NULL OR documents.id IS NOT NULL)
            ORDER BY objects.path, objects.key, documents.path, documents.key, assets.path, assets.filename',
            [$this->model->getSourceId(), $this->model->getSourceType()]);

        foreach ($data as $d) {
            $this->model->addRequirement($d['targetid'], $d['targettype']);
        }
    }

    public function getFilterRequiresByPath(
        ?int $offset = null,
        ?int $limit = null,
        ?string $value = null,
        ?string $orderBy = null,
        ?string $orderDirection = null): array
    {

        $sourceId = (int)$this->model->getSourceId();

        if (in_array($this->model->getSourceType(), ['object', 'document', 'asset'])) {
            $sourceType = $this->model->getSourceType();
        } else {
            throw new SuspiciousOperationException('Illegal source type ' . $this->model->getSourceType());
        }

        if (!in_array($orderBy, ['id', 'type', 'path'])) {
            $orderBy = 'id';
        }

        if (!in_array($orderDirection, ['ASC', 'DESC'])) {
            $orderDirection = 'ASC';
        }

        //filterRequiresByPath
        $params = [
            'sourceType' => $sourceType,
            'sourceId'   => $sourceId,
            'value'      => preg_quote((string) $value, '/'),
        ];

        $types = [
            'sourceType' => ParameterType::STRING,
            'sourceId'   => ParameterType::INTEGER,
            'value'      => ParameterType::STRING,
        ];

        $query = sprintf(
            '
        SELECT id, type
        FROM (
            SELECT d.targetid as id, d.targettype as type
            FROM dependencies d
            INNER JOIN objects o ON o.id = d.targetid AND d.targettype= "object"
            WHERE d.sourcetype = :sourceType AND d.sourceid = :sourceId AND LOWER(CONCAT(o.path, o.key)) RLIKE :value
            UNION
            SELECT d.targetid as id, d.targettype as type
            FROM dependencies d
            INNER JOIN documents doc ON doc.id = d.targetid AND d.targettype= "document"
            WHERE d.sourcetype = :sourceType AND d.sourceid = :sourceId AND LOWER(CONCAT(doc.path, doc.key)) RLIKE :value
            UNION
            SELECT d.targetid as id, d.targettype as type
            FROM dependencies d
            INNER JOIN assets a ON a.id = d.targetid AND d.targettype= "asset"
            WHERE d.sourcetype = :sourceType AND d.sourceid = :sourceId AND LOWER(CONCAT(a.path, a.filename)) RLIKE :value
        ) dep
        ORDER BY %s %s',
            $orderBy, $orderDirection
        );

        if ($offset !== null && $limit !== null) {
            $query .= sprintf(' LIMIT %d,%d', $offset, $limit);
        }

        $requiresByPath = $this->db->fetchAllAssociative($query, $params, $types);

        if (count($requiresByPath) > 0) {
            return $requiresByPath;
        }

        return [];
    }

    public function getFilterRequiredByPath(
        ?int $offset = null,
        ?int $limit = null,
        ?string $value = null,
        ?string $orderBy = null,
        ?string $orderDirection = null
    ): array {

        $targetId = (int)$this->model->getSourceId();

        if (in_array($this->model->getSourceType(), ['object', 'document', 'asset'])) {
            $targetType = $this->model->getSourceType();
        } else {
            throw new SuspiciousOperationException('Illegal source type ' . $this->model->getSourceType());
        }

        if (!in_array($orderBy, ['id', 'type', 'path'])) {
            $orderBy = 'id';
        }

        if (!in_array($orderDirection, ['ASC', 'DESC'])) {
            $orderDirection = 'ASC';
        }

        //filterRequiredByPath
        $params = [
            'targetType' => $targetType,
            'targetId'   => $targetId,
            'value'      => preg_quote((string) $value, '/'),
        ];

        $types = [
            'targetType' => ParameterType::STRING,
            'targetId'   => ParameterType::INTEGER,
            'value'      => ParameterType::STRING,
        ];

        $query = sprintf(
            '
        SELECT id, type
        FROM (
            SELECT d.sourceid as id, d.sourcetype as type
            FROM dependencies d
            INNER JOIN objects o ON o.id = d.sourceid AND d.sourcetype = "object"
            WHERE d.targettype = :targetType AND d.targetid = :targetId AND LOWER(CONCAT(o.path, o.key)) RLIKE :value
            UNION
            SELECT d.sourceid as id, d.sourcetype as type
            FROM dependencies d
            INNER JOIN documents doc ON doc.id = d.sourceid AND d.sourcetype = "document"
            WHERE d.targettype = :targetType AND d.targetid = :targetId AND LOWER(CONCAT(doc.path, doc.key)) RLIKE :value
            UNION
            SELECT d.sourceid as id, d.sourcetype as type
            FROM dependencies d
            INNER JOIN assets a ON a.id = d.sourceid AND d.sourcetype = "asset"
            WHERE d.targettype = :targetType AND d.targetid = :targetId AND LOWER(CONCAT(a.path, a.filename)) RLIKE :value
        ) dep
        ORDER BY %s %s',
            $orderBy, $orderDirection
        );

        if ($offset !== null && $limit !== null) {
            $query .= sprintf(' LIMIT %d,%d', $offset, $limit);
        }

        $requiredByPath = $this->db->fetchAllAssociative($query, $params, $types);

        if (count($requiredByPath) > 0) {
            return $requiredByPath;
        }

        return [];
    }

    /**
     * The dependencies on the element go right away. The sanity check of a source may never run or fail to save it.
     */
    public function cleanAllForElement(Element\ElementInterface $element): void
    {
        try {
            $id = $element->getId();
            $type = Element\Service::getElementType($element);

            //schedule for sanity check
            $data = $this->db->fetchAllAssociative(
                'SELECT `sourceid`, `sourcetype` FROM dependencies WHERE targettype = ? AND targetid = ?',
                [$type, $id]
            );
            foreach ($data as $row) {
                OpenDxp::getContainer()->get('messenger.bus.opendxp-core')->dispatch(
                    new SanityCheckMessage($row['sourcetype'], $row['sourceid'])
                );
            }

            $this->db->executeStatement(
                'DELETE FROM dependencies WHERE (sourceid = ? AND sourcetype = ?) OR (targetid = ? AND targettype = ?)',
                [$id, $type, $id, $type]
            );
        } catch (Exception $e) {
            Logger::error((string) $e);
        }
    }

    /**
     * Clear all relations in the database for current source id
     */
    public function clear(): void
    {
        try {
            $this->db->executeStatement(
                'DELETE FROM dependencies WHERE sourceid = ? AND sourcetype = ?',
                [$this->model->getSourceId(), $this->model->getSourceType()]
            );
        } catch (Exception $e) {
            Logger::error((string) $e);
        }
    }

    /**
     * Save to database
     */
    public function save(): void
    {
        // get existing dependencies
        $existingDependenciesRaw = $this->db->fetchAllAssociative(
            'SELECT id, targetType, targetId FROM dependencies WHERE sourceType = ? AND sourceId = ?',
            [$this->model->getSourceType(), $this->model->getSourceId()]
        );

        $existingDepencies = [];
        foreach ($existingDependenciesRaw as $dep) {
            $targetType = $dep['targetType'];
            $targetId = $dep['targetId'];
            $rowId = $dep['id'];
            if (!isset($existingDepencies[$targetType])) {
                $existingDepencies[$targetType] = [];
            }
            $existingDepencies[$targetType][$targetId] = $rowId;
        }

        $requires = $this->model->getRequires();

        // now calculate the delta, everything that stays in existingDependencies has to be deleted
        $newData = [];
        foreach ($requires as $r) {
            $targetType = $r['type'];
            $targetId = $r['id'];
            if ($targetType && $targetId) {
                if (!isset($existingDepencies[$targetType][$targetId])) {
                    // mark for insertion
                    $newData[] = $r;
                } else {
                    // unmark for deletion
                    unset($existingDepencies[$targetType][$targetId]);
                }
            }
        }

        // collect all IDs for deletion
        $idsForDeletion = [];
        foreach ($existingDepencies as $targetIds) {
            foreach ($targetIds as $rowId) {
                $idsForDeletion[] = $rowId;
            }
        }

        if ($idsForDeletion) {
            $this->db->executeStatement('DELETE FROM dependencies WHERE id IN (?)', [$idsForDeletion], [ArrayParameterType::INTEGER]);
        }

        if (!$newData) {
            return;
        }

        $maxAttempts = 5;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $this->insertInTransaction($newData);

                return;
            } catch (RetryableException $e) {
                // a deadlock also rolls back an outer transaction, so only the caller can start that one again
                if ($attempt === $maxAttempts || $this->db->getTransactionNestingLevel() > 0) {
                    throw $e;
                }

                Logger::warn(sprintf('Saving the dependencies failed in attempt %d of %d: %s', $attempt, $maxAttempts, $e->getMessage()));
                usleep(random_int(1, 5) * 100000);
            }
        }
    }

    /**
     * One transaction, because otherwise each insert waits for the disk.
     *
     * @param list<array{type: string, id: int}> $targets
     */
    private function insertInTransaction(array $targets): void
    {
        Helper::transactional($this->db, function () use ($targets): void {
            foreach ($targets as $target) {
                try {
                    $this->db->insert('dependencies', [
                        'sourceid' => $this->model->getSourceId(),
                        'sourcetype' => $this->model->getSourceType(),
                        'targetid' => $target['id'],
                        'targettype' => $target['type'],
                    ]);
                } catch (UniqueConstraintViolationException) {
                }
            }
        });
    }

    /**
     * Loads the relations that need the given source element
     */
    public function getRequiredBy(?int $offset = null, ?int $limit = null): array
    {
        $query = '
            SELECT dependencies.sourceid, dependencies.sourcetype FROM dependencies
            LEFT JOIN objects ON dependencies.sourceid=objects.id AND dependencies.sourcetype="object"
            LEFT JOIN assets ON dependencies.sourceid=assets.id AND dependencies.sourcetype="asset"
            LEFT JOIN documents ON dependencies.sourceid=documents.id AND dependencies.sourcetype="document"
            WHERE dependencies.targettype = ? AND dependencies.targetid = ?
                AND (objects.id IS NOT NULL OR assets.id IS NOT NULL OR documents.id IS NOT NULL)
            ORDER BY objects.path, objects.key, documents.path, documents.key, assets.path, assets.filename
        ';

        if ($offset !== null && $limit !== null) {
            $query .= sprintf(' LIMIT %d,%d', $offset, $limit);
        }

        $data = $this->db->fetchAllAssociative($query, [$this->model->getSourceType(), $this->model->getSourceId()]);

        $requiredBy = [];

        foreach ($data as $d) {
            $requiredBy[] = [
                'id' => $d['sourceid'],
                'type' => $d['sourcetype'],
            ];
        }

        return $requiredBy;
    }

    public function getRequiredByWithPath(?int $offset = null, ?int $limit = null, ?string $orderBy = null, ?string $orderDirection = null): array
    {
        $targetId = $this->model->getSourceId();

        if (in_array($this->model->getSourceType(), ['object', 'document', 'asset'])) {
            $targetType = $this->model->getSourceType();
        } else {
            throw new SuspiciousOperationException('Illegal source type ' . $this->model->getSourceType());
        }

        if (!in_array($orderBy, ['id', 'type', 'path'])) {
            $orderBy = 'id';
        }

        if (!in_array($orderDirection, ['ASC', 'DESC'])) {
            $orderDirection = 'ASC';
        }

        $params = [
            'targetType' => $targetType,
            'targetId'   => $targetId,
        ];

        $types = [
            'targetType' => ParameterType::STRING,
            'targetId'   => ParameterType::INTEGER,
        ];

        $query = sprintf(
            '
            SELECT id, type, path
            FROM (
                SELECT d.sourceid as id, d.sourcetype as `type`, CONCAT(o.path, o.key) as `path`
                FROM dependencies d
                JOIN objects o ON o.id = d.sourceid
                WHERE d.targettype = :targetType AND d.targetid = :targetId AND d.sourceType = "object"
                UNION
                SELECT d.sourceid as id, d.sourcetype as `type`, CONCAT(doc.path, doc.key) as `path`
                FROM dependencies d
                JOIN documents doc ON doc.id = d.sourceid
                WHERE d.targettype = :targetType AND d.targetid = :targetId AND d.sourceType = "document"
                UNION
                SELECT d.sourceid as id, d.sourcetype as `type`, CONCAT(a.path, a.filename) as `path`
                FROM dependencies d
                JOIN assets a ON a.id = d.sourceid
                WHERE d.targettype = :targetType AND d.targetid = :targetId AND d.sourceType = "asset"
            ) dep
            ORDER BY %s %s',
            $orderBy, $orderDirection
        );

        if (is_int($offset) && is_int($limit)) {
            $query .= sprintf(' LIMIT %d,%d', $offset, $limit);
        }

        return $this->db->fetchAllAssociative($query, $params, $types);
    }

    /**
     * get total count of required by records
     */
    public function getRequiredByTotalCount(): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM dependencies
                LEFT JOIN objects ON dependencies.sourceid=objects.id AND dependencies.sourcetype="object"
                LEFT JOIN assets ON dependencies.sourceid=assets.id AND dependencies.sourcetype="asset"
                LEFT JOIN documents ON dependencies.sourceid=documents.id AND dependencies.sourcetype="document"
                WHERE dependencies.targettype = ? AND dependencies.targetid = ?
                    AND (objects.id IS NOT NULL OR assets.id IS NOT NULL OR documents.id IS NOT NULL)',
            [$this->model->getSourceType(), $this->model->getSourceId()]
        );
    }
}
