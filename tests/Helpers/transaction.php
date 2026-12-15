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
use OpenDxp\Event\VersionEvents;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Test\Factory\AbstractElementFactory;
use OpenDxp\TestFoundation\Concurrency;

function createGrandparent(AbstractElementFactory $parents, AbstractElementFactory $children): ElementInterface
{
    $grandparent = $parents->create();
    $parent = $parents->withParent($grandparent)->create();
    $children->withParent($parent)->create();

    return $grandparent;
}

function createDeadlockRows(): void
{
    // The database snapshot restores only the tables it knows, so the table stays for the next test.
    Db::get()->executeStatement('CREATE TABLE IF NOT EXISTS deadlock_rows (id INT PRIMARY KEY, v INT) ENGINE=InnoDB');
    Db::get()->executeStatement(sprintf(
        'INSERT IGNORE INTO deadlock_rows VALUES %s',
        implode(', ', array_map(static fn (int $id): string => sprintf('(%d, 0)', $id), range(1, 1000))),
    ));
}

function createConnection(): Connection
{
    return DriverManager::getConnection(Db::get()->getParams());
}

function isRowLocked(Connection $db, string $table, int $id): bool
{
    return $db->fetchOne(sprintf('SELECT id FROM %s WHERE id = ? FOR UPDATE SKIP LOCKED', $table), [$id]) === false;
}

function waitForLockedRow(int $id): void
{
    $db = createConnection();
    $deadline = microtime(true) + 10;
    while (!isRowLocked($db, 'deadlock_rows', $id) && microtime(true) < $deadline) {
        usleep(10_000);
    }
    $db->close();
}

/**
 * Runs $victim against a second process. That process locks the rows of the given statements and rows 2 to 1000 of
 * `deadlock_rows`. Once $victim locks row 1, the process writes row 1 as well. When $victim then writes a row of the
 * process, InnoDB rolls back $victim, because it has changed fewer rows.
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
            $db->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id > 1');
            waitForLockedRow(1);
            $db->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id = 1');
            $db->commit();
        },
    );

    return $result;
}

/**
 * Runs $waiting while another connection holds row 2 of `deadlock_rows`. Writing the row then fails after a second
 * with a lock wait timeout.
 */
function runIntoLockWaitTimeout(Closure $waiting): void
{
    $holder = createConnection();
    $holder->beginTransaction();
    $holder->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id = 2');

    $db = Db::get();
    $hadSavepoints = $db->getNestTransactionsWithSavepoints();
    $db->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

    try {
        $waiting();
    } finally {
        while ($db->isTransactionActive()) {
            $db->rollBack();
        }
        $db->setNestTransactionsWithSavepoints($hadSavepoints);
        $db->executeStatement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        $holder->close();
    }
}

function lockDeadlockRow(): void
{
    Db::get()->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id = 1');
}

function writeLockedRow(): void
{
    Db::get()->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id = 2');
}

function writeIntoDeadlock(): void
{
    lockDeadlockRow();
    writeLockedRow();
}

/**
 * The first save of a version runs $failure.
 *
 * @return Closure(): int the number of saves of a version so far
 */
function failFirstVersionSave(Closure $failure): Closure
{
    $saves = 0;
    OpenDxp::getEventDispatcher()->addListener(
        VersionEvents::PRE_SAVE,
        static function () use (&$saves, $failure): void {
            if (++$saves === 1) {
                $failure();
            }
        },
    );

    return static function () use (&$saves): int {
        return $saves;
    };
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

function useSavepoints(bool $isEnabled): void
{
    // The setting ends with a process of Concurrency::run(), and runIntoLockWaitTimeout() restores it.
    Db::get()->setNestTransactionsWithSavepoints($isEnabled);
}
