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

use Doctrine\DBAL\Exception\DeadlockException;
use OpenDxp\Db;
use OpenDxp\Model\Dependency;
use OpenDxp\TestFoundation\Concurrency;
use OpenDxp\Tests\Value\TransactionOutcome;

function insertDependency(int $sourceId, int $targetId): void
{
    Db::get()->insert('dependencies', [
        'sourcetype' => 'object',
        'sourceid' => $sourceId,
        'targettype' => 'object',
        'targetid' => $targetId,
    ]);
}

function saveDependencies(int $sourceId, int ...$targetIds): void
{
    $dependency = new Dependency();
    $dependency->setSourceId($sourceId);
    $dependency->setSourceType('object');
    foreach ($targetIds as $targetId) {
        $dependency->addRequirement($targetId, 'object');
    }
    $dependency->save();
}

/**
 * Reads uncommitted rows, because a locking read could also stop at a neighbouring row.
 */
function waitForUncommittedDependency(int $sourceId, int $targetId): void
{
    $db = createConnection();
    $db->executeStatement('SET SESSION TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
    $deadline = microtime(true) + 10;
    while ($db->fetchOne('SELECT id FROM dependencies WHERE sourceid = ? AND targetid = ?', [$sourceId, $targetId]) === false) {
        if (microtime(true) > $deadline) {
            throw new LogicException(sprintf('The dependency on %d is not inserted.', $targetId));
        }
        usleep(10_000);
    }
    $db->close();
}

/**
 * Runs $victim, which saves the dependencies on 1 and 2, against a process that inserts them in the opposite order.
 * InnoDB rolls back $victim, because it changed fewer rows.
 *
 * Each test needs a source of its own. Rows that a test before deleted can still be in the index, and an insert next to
 * them locks more than its own row.
 *
 * @param Closure(): TransactionOutcome $victim
 */
function runIntoDependencyDeadlock(int $sourceId, Closure $victim): TransactionOutcome
{
    [$outcome] = Concurrency::run(
        static function () use ($victim): TransactionOutcome {
            waitForLockedRow(2);

            return $victim();
        },
        static function () use ($sourceId): void {
            $db = Db::get();
            $db->beginTransaction();
            insertDependency($sourceId, 2);
            $db->executeStatement('UPDATE deadlock_rows SET counter = counter + 1');
            waitForUncommittedDependency($sourceId, 1);
            insertDependency($sourceId, 1);
            $db->commit();
        },
    );

    return $outcome;
}

beforeEach(function () {
    createDeadlockRows();
});

it('retries saving dependencies after a deadlock in its own transaction', function () {
    $outcome = runIntoDependencyDeadlock(900001, static fn (): TransactionOutcome => new TransactionOutcome(
        exception: findException(static fn () => saveDependencies(900001, 1, 2, 3)),
        level: Db::get()->getTransactionNestingLevel(),
    ));

    expect($outcome)->toEqual(new TransactionOutcome(exception: null, level: 0))
        ->and(Db::get()->fetchFirstColumn('SELECT targetid FROM dependencies WHERE sourceid = ? ORDER BY targetid', [900001]))
        ->toEqual([1, 2, 3]);
});

it('throws a deadlock while saving dependencies in an outer transaction', function (int $sourceId, bool $hasSavepoints) {
    $outcome = runIntoDependencyDeadlock($sourceId, static function () use ($sourceId, $hasSavepoints): TransactionOutcome {
        Db::get()->setNestTransactionsWithSavepoints($hasSavepoints);
        Db::get()->beginTransaction();

        return new TransactionOutcome(
            exception: findException(static fn () => saveDependencies($sourceId, 1, 2, 3)),
            level: Db::get()->getTransactionNestingLevel(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 1));
})->with([
    'with savepoints' => [900002, true],
    'without savepoints' => [900003, false],
]);
