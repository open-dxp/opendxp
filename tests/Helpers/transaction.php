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
 * @copyright  Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OpenDxp\Db;
use OpenDxp\TestFoundation\Concurrency;

function createDeadlockRows(): void
{
    // The database snapshot restores only the tables it knows, so the table stays for the next test.
    Db::get()->executeStatement(
        'CREATE TABLE IF NOT EXISTS deadlock_rows (id INT PRIMARY KEY, counter INT) ENGINE=InnoDB',
    );
    $inserted = Db::get()->executeStatement(sprintf(
        'INSERT IGNORE INTO deadlock_rows VALUES %s',
        implode(', ', array_map(static fn (int $id): string => sprintf('(%d, 0)', $id), range(1, 1000))),
    ));

    if ($inserted > 0) {
        // MySQL can keep the statistics of the empty table. It then updates the rows with a full scan, which locks all
        // of them, and no deadlock happens.
        Db::get()->fetchAllAssociative('ANALYZE TABLE deadlock_rows');
    }
}

function createConnection(): Connection
{
    return DriverManager::getConnection(Db::get()->getParams());
}

function isRowLocked(Connection $db, string $table, int $id): bool
{
    if ($db->fetchOne(sprintf('SELECT id FROM %s WHERE id = ?', $table), [$id]) === false) {
        throw new LogicException(sprintf('Row %d of %s is not visible to a second connection.', $id, $table));
    }

    return $db->fetchOne(sprintf('SELECT id FROM %s WHERE id = ? FOR UPDATE SKIP LOCKED', $table), [$id]) === false;
}

function waitForLockedRow(int $id): void
{
    $db = createConnection();
    $deadline = microtime(true) + 10;
    while (!isRowLocked($db, 'deadlock_rows', $id)) {
        if (microtime(true) > $deadline) {
            throw new LogicException(sprintf('Row %d of deadlock_rows stays unlocked.', $id));
        }
        usleep(10_000);
    }
    $db->close();
}

function holdRow(string $table, int $id): Connection
{
    $holder = createConnection();
    $holder->beginTransaction();
    $holder->fetchOne(sprintf('SELECT id FROM %s WHERE id = ? FOR UPDATE', $table), [$id]);

    return $holder;
}

/**
 * Runs $victim against a second process. The process locks the rows of the given statements and rows 2 to 1000 of
 * `deadlock_rows`. Once $victim holds row 1, the process writes row 1 too. When $victim then writes one of the held
 * rows, InnoDB rolls back $victim, because it changed fewer rows.
 *
 * @template T
 *
 * @param Closure(): T $victim
 *
 * @return T
 */
function runIntoDeadlock(Closure $victim, string ...$lockStatements): mixed
{
    [$result] = Concurrency::run(
        static function () use ($victim): mixed {
            waitForLockedRow(2);

            return $victim();
        },
        static function () use ($lockStatements): void {
            $db = Db::get();
            $db->beginTransaction();
            foreach ($lockStatements as $statement) {
                $db->executeStatement($statement);
            }
            $db->executeStatement('UPDATE deadlock_rows SET counter = counter + 1 WHERE id > 1');
            waitForLockedRow(1);
            $db->executeStatement('UPDATE deadlock_rows SET counter = counter + 1 WHERE id = 1');
            $db->commit();
        },
    );

    return $result;
}

function writeVictimRow(): void
{
    Db::get()->executeStatement('UPDATE deadlock_rows SET counter = counter + 1 WHERE id = 1');
}

function writeHeldRow(): void
{
    Db::get()->executeStatement('UPDATE deadlock_rows SET counter = counter + 1 WHERE id = 2');
}

function writeIntoDeadlock(): void
{
    writeVictimRow();
    writeHeldRow();
}

/**
 * @return class-string<Throwable>|null
 */
function findException(Closure $call): ?string
{
    try {
        $call();
    } catch (Throwable $throwable) {
        return $throwable::class;
    }

    return null;
}
