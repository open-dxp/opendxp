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
use Doctrine\DBAL\Exception\DriverException;
use OpenDxp\Db;
use OpenDxp\Model\Dependency;
use OpenDxp\TestFoundation\Concurrency;
use OpenDxp\Tests\Value\TransactionOutcome;

const DEPENDENCY_SOURCE = 900001;

function insertDependency(int $targetId): void
{
    Db::get()->insert('dependencies', [
        'sourcetype' => 'object',
        'sourceid' => DEPENDENCY_SOURCE,
        'targettype' => 'object',
        'targetid' => $targetId,
    ]);
}

function saveDependencies(int ...$targetIds): void
{
    $dependency = new Dependency();
    $dependency->setSourceId(DEPENDENCY_SOURCE);
    $dependency->setSourceType('object');
    foreach ($targetIds as $targetId) {
        $dependency->addRequirement($targetId, 'object');
    }
    $dependency->save();
}

function waitForLockedDependency(int $targetId): void
{
    $db = createConnection();
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        try {
            $db->fetchOne(
                "SELECT id FROM dependencies WHERE sourcetype = 'object' AND sourceid = ? AND targettype = 'object' AND targetid = ? FOR UPDATE NOWAIT",
                [DEPENDENCY_SOURCE, $targetId],
            );
        } catch (DriverException $e) {
            // MariaDB and MySQL have different codes for a locked row with NOWAIT.
            if (!in_array($e->getCode(), [1205, 3572], true)) {
                throw $e;
            }
            $db->close();

            return;
        }
        usleep(10_000);
    }

    throw new LogicException(sprintf('The dependency on %d stays unlocked.', $targetId));
}

/**
 * Runs $victim, which saves the dependencies on 1 and 2, against a process that inserts them in the opposite order.
 * InnoDB rolls back $victim, because it changed fewer rows.
 *
 * @param Closure(): TransactionOutcome $victim
 */
function runIntoDependencyDeadlock(Closure $victim): TransactionOutcome
{
    [$outcome] = Concurrency::run(
        static function () use ($victim): TransactionOutcome {
            waitForLockedRow(2);

            return $victim();
        },
        static function (): void {
            $db = Db::get();
            $db->beginTransaction();
            insertDependency(2);
            $db->executeStatement('UPDATE deadlock_rows SET counter = counter + 1');
            waitForLockedDependency(1);
            insertDependency(1);
            $db->commit();
        },
    );

    return $outcome;
}

beforeEach(function () {
    createDeadlockRows();
});

it('retries saving dependencies after a deadlock in its own transaction', function () {
    $outcome = runIntoDependencyDeadlock(static fn (): TransactionOutcome => new TransactionOutcome(
        exception: findException(static fn () => saveDependencies(1, 2, 3)),
        level: Db::get()->getTransactionNestingLevel(),
    ));

    expect($outcome)->toEqual(new TransactionOutcome(exception: null, level: 0))
        ->and(Db::get()->fetchFirstColumn('SELECT targetid FROM dependencies WHERE sourceid = ? ORDER BY targetid', [DEPENDENCY_SOURCE]))
        ->toEqual([1, 2, 3]);
});

it('throws a deadlock while saving dependencies in an outer transaction', function (bool $hasSavepoints) {
    $outcome = runIntoDependencyDeadlock(static function () use ($hasSavepoints): TransactionOutcome {
        Db::get()->setNestTransactionsWithSavepoints($hasSavepoints);
        Db::get()->beginTransaction();

        return new TransactionOutcome(
            exception: findException(static fn () => saveDependencies(1, 2, 3)),
            level: Db::get()->getTransactionNestingLevel(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 1));
})->with([
    'with savepoints' => true,
    'without savepoints' => false,
]);
