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
    // The snapshot of the test case restores only the tables it knows, so the table stays for the next test.
    Db::get()->executeStatement('CREATE TABLE IF NOT EXISTS deadlock_rows (id INT PRIMARY KEY, v INT) ENGINE=InnoDB');
    Db::get()->executeStatement(sprintf(
        'INSERT IGNORE INTO deadlock_rows VALUES %s',
        implode(', ', array_map(static fn (int $id): string => sprintf('(%d, 0)', $id), range(1, 1000))),
    ));
}

function getLockName(string $name): string
{
    // Named locks hold for the whole server, which the slots of other test runs share.
    return sprintf('%s.%s', Db::get()->getDatabase(), $name);
}

function takeLock(string $name): void
{
    Db::get()->fetchOne('SELECT GET_LOCK(?, 10)', [getLockName($name)]);
}

function releaseLock(string $name): void
{
    Db::get()->fetchOne('SELECT RELEASE_LOCK(?)', [getLockName($name)]);
}

function awaitLock(string $name): void
{
    $deadline = microtime(true) + 10;
    $lockName = getLockName($name);
    while (Db::get()->fetchOne('SELECT IS_USED_LOCK(?)', [$lockName]) === null && microtime(true) < $deadline) {
        usleep(10_000);
    }
}

/**
 * The second process locks the rows 2 to 1000 of `deadlock_rows` and the rows of the given statements. Then it waits
 * until $victim has locked row 1 with `lockDeadlockRow()` and writes row 1 itself. $victim writes one of the locked
 * rows next, and the server picks the process with fewer locked rows as the victim of the deadlock.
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
            takeLock('victim');
            awaitLock('rows');

            return $victim();
        },
        static function () use ($lockStatements): void {
            $db = Db::get();
            $db->beginTransaction();
            $db->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id > 1');
            foreach ($lockStatements as $statement) {
                $db->executeStatement($statement);
            }
            takeLock('rows');
            awaitLock('victim');
            takeLock('victim');
            $db->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id = 1');
            $db->commit();
        },
    );

    return $result;
}

/**
 * The second process holds row 2 of `deadlock_rows` for two seconds, so $waiting runs into a lock wait timeout when
 * it writes the row.
 *
 * @template T
 *
 * @param Closure(): T $waiting
 *
 * @return T
 */
function runIntoLockWaitTimeout(Closure $waiting): mixed
{
    [$result] = Concurrency::run(
        static function () use ($waiting): mixed {
            Db::get()->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            awaitLock('rows');

            return $waiting();
        },
        static function (): void {
            $db = Db::get();
            $db->beginTransaction();
            $db->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id = 2');
            takeLock('rows');
            sleep(2);
            $db->commit();
        },
    );

    return $result;
}

function lockDeadlockRow(): void
{
    Db::get()->executeStatement('UPDATE deadlock_rows SET v = v + 1 WHERE id = 1');
    releaseLock('victim');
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
    // Only a process of Concurrency::run() calls this, so the setting ends with the process.
    Db::get()->setNestTransactionsWithSavepoints($isEnabled);
}
