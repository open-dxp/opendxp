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
 * @copyright  Copyright (c) Pimcore GmbH (https://pimcore.com)
 * @copyright  Modification Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Db;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Types\Type;
use Exception;
use LogicException;
use OpenDxp\Logger;
use OpenDxp\Model\Element\SaveBatch;
use OpenDxp\Model\Element\ValidationException;
use Throwable;

class Helper
{
    /**
     * @param array<string, mixed> $data The data to be inserted or updated into the database table.
     * Array key corresponds to the database column, array value to the actual value.
     * @param string[] $keys If the table needs to be updated, the columns listed in this parameter will be used as criteria/condition for the where clause.
     * Typically, these are the primary key columns.
     * The values for the specified keys are read from the $data parameter.
     */
    public static function upsert(Connection $connection, string $table, array $data, array $keys, bool $quoteIdentifiers = true): int|string
    {
        try {
            $data = $quoteIdentifiers ? self::quoteDataIdentifiers($connection, $data) : $data;

            return $connection->insert($table, $data);
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
            $critera = [];
            foreach ($keys as $key) {
                $key = $quoteIdentifiers ? $connection->quoteIdentifier($key) : $key;
                $critera[$key] = $data[$key] ?? throw new LogicException(sprintf('Key "%s" passed for upsert not found in data', $key));
            }

            return $connection->update($table, $data, $critera);
        }
    }

    /**
     * Same result as upsert() with a single statement. Only for tables whose primary key is the only unique index: with
     * another one the statement would change the row of a different element instead of failing.
     *
     * @internal
     *
     * @param array<string, mixed> $data
     */
    public static function insertOrUpdateByPrimaryKey(Connection $connection, string $table, array $data): void
    {
        $columns = array_map($connection->quoteIdentifier(...), array_keys($data));

        $connection->executeStatement(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s',
                $connection->quoteIdentifier($table),
                implode(', ', $columns),
                implode(', ', array_fill(0, count($columns), '?')),
                implode(', ', array_map(static fn (string $column): string => sprintf('%1$s = VALUES(%1$s)', $column), $columns))
            ),
            array_values($data)
        );
    }

    /**
     * @deprecated since OpenDXP 1.3 and will be removed in 2.0.
     */
    public static function fetchPairs(Connection $db, string $sql, array $params = [], array $types = []): array
    {
        $stmt = $db->executeQuery($sql, $params, $types);
        $data = [];
        if ($stmt instanceof Result) {
            while ($row = $stmt->fetchNumeric()) {
                $data[$row[0]] = $row[1];
            }
        }

        return $data;
    }

    /**
     * @deprecated since OpenDXP 1.3 and will be removed in 2.0.
     */
    public static function selectAndDeleteWhere(Connection $db, string $table, string $idColumn = 'id', string $where = ''): void
    {
        $sql = 'SELECT ' . $db->quoteIdentifier($idColumn) . '  FROM ' . $table;

        if ($where) {
            $sql .= ' WHERE ' . $where;
        }

        $idsForDeletion = $db->fetchFirstColumn($sql);

        if ($idsForDeletion !== []) {
            $chunks = array_chunk($idsForDeletion, 1000);
            foreach ($chunks as $chunk) {
                $db->executeStatement(
                    'DELETE FROM ' . $table . ' WHERE ' . $idColumn . ' IN (?)',
                    [$chunk],
                    [ArrayParameterType::INTEGER]
                );
            }
        }
    }

    public static function queryIgnoreError(Connection $db, string $sql, array $exclusions = []): ?\Doctrine\DBAL\Result
    {
        try {
            return $db->executeQuery($sql);
        } catch (Exception $e) {
            foreach ($exclusions as $exclusion) {
                if ($e instanceof $exclusion) {
                    throw new ValidationException($e->getMessage(), 0, $e);
                }
            }
            // we simply ignore the error
        }

        return null;
    }

    /**
     * @deprecated since OpenDXP 1.3 and will be removed in 2.0. Use parameterized queries with ? or :name placeholders instead.
     */
    public static function quoteInto(Connection $db, string $text, mixed $value, int|string|Type|null $type = null, ?int $count = null): array|string
    {
        if ($count === null) {
            return str_replace('?', $db->quote($value, $type), $text);
        }

        return implode($db->quote($value, $type), explode('?', $text, $count + 1));
    }

    public static function escapeLike(string $like): string
    {
        return str_replace(['_', '%'], ['\\_', '\\%'], $like);
    }

    public static function quoteDataIdentifiers(Connection $db, array $data): array
    {
        $newData = [];
        foreach ($data as $key => $value) {
            $newData[$db->quoteIdentifier($key)] = $value;
        }

        return $newData;
    }

    /**
     * Rolls back to the level without throwing, so the exception of the caller stays the one that is thrown. Returns
     * false when the transaction at the level is lost or the level is not reached, because then only the code that
     * opened the transaction may start it again.
     *
     * @internal
     */
    public static function restoreTransactionLevel(Connection $db, int $level): bool
    {
        $isSavepointLost = false;

        while (($current = $db->getTransactionNestingLevel()) > $level) {
            try {
                $db->rollBack();

                continue;
            } catch (Throwable $e) {
                Logger::error((string) $e);
            }

            if ($db->getTransactionNestingLevel() < $current) {
                continue;
            }

            // A deadlock drops the savepoint with the transaction, and commit() lowers the level even when it fails.
            $isSavepointLost = true;

            try {
                $db->commit();
            } catch (Throwable) {
            }

            if ($db->getTransactionNestingLevel() >= $current) {
                Logger::warn(sprintf('The transaction level stays at %d instead of %d.', $current, $level));

                break;
            }
        }

        if ($db->getTransactionNestingLevel() === $level && ($level === 0 || (!$isSavepointLost && !$db->isRollbackOnly()))) {
            return true;
        }

        SaveBatch::markTransactionAsLost();

        return false;
    }

    /**
     * @internal
     */
    public static function beginTransaction(Connection $db): void
    {
        SaveBatch::assertTransaction();
        $db->beginTransaction();

        // DBAL keeps the rollback-only mark when it loses the connection.
        // See https://github.com/doctrine/dbal/issues/7545
        if ($db->getTransactionNestingLevel() === 1 && $db->isRollbackOnly()) {
            $db->rollBack();
            $db->beginTransaction();
        }
    }

    /**
     * Runs the function in a transaction like Connection::transactional(). On failure it restores the transaction level
     * and rethrows the original exception, even when the rollback fails.
     *
     * @template T
     *
     * @param Closure(Connection): T $func
     *
     * @return T
     *
     * @internal
     */
    public static function transactional(Connection $db, Closure $func): mixed
    {
        $level = $db->getTransactionNestingLevel();

        try {
            self::beginTransaction($db);
            $result = $func($db);
            $db->commit();
        } catch (Throwable $e) {
            self::restoreTransactionLevel($db, $level);

            throw $e;
        }

        return $result;
    }
}
