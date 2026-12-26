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

namespace OpenDxp\Model\Element;

use Closure;
use Doctrine\DBAL\Exception\DriverException;
use LogicException;
use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db;
use OpenDxp\Db\Helper;
use Throwable;

/**
 * Saves many data objects in one database transaction, for example in an import.
 *
 * A failed save() throws as usual and takes back only itself, so the callback can catch the exception and go on. An
 * exception that leaves the callback takes back the whole batch. The database cannot take back files, so a batch refuses
 * to delete or move an asset or to give it new data.
 *
 * The POST events run before the commit. In a transaction of the caller, only the commit of the caller makes the batch
 * visible.
 */
final class SaveBatch
{
    private const string SAVEPOINT = 'opendxp_save_batch';

    /** @var array<string, array{Closure, array<mixed>}> */
    private static array $deferred = [];

    private static bool $active = false;

    private static bool $isTransactionLost = false;

    private static int $transactionLevel = 0;

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     *
     * @throws Throwable
     */
    public static function run(callable $callback): mixed
    {
        if (self::$active) {
            return $callback();
        }

        $db = Db::get();
        $levelAtEntry = $db->getTransactionNestingLevel();
        $hasSavepoints = $db->getNestTransactionsWithSavepoints();
        self::$active = true;
        self::$transactionLevel = $levelAtEntry + 1;

        try {
            if ($levelAtEntry === 0) {
                // a failed save() takes back only itself
                $db->setNestTransactionsWithSavepoints(true);
            }

            return Helper::transactional($db, static function () use ($db, $callback): mixed {
                $db->createSavepoint(self::SAVEPOINT);
                $result = $callback();
                self::assertTransaction();

                return $result;
            });
        } catch (Throwable $e) {
            // The objects in memory have values and IDs that the database does not have.
            RuntimeCache::clear();

            throw $e;
        } finally {
            if ($db->getTransactionNestingLevel() === 0) {
                $db->setNestTransactionsWithSavepoints($hasSavepoints);
            }
            $deferred = self::$deferred;
            self::$deferred = [];
            self::$active = false;
            self::$isTransactionLost = false;

            // also after a failure, because a DDL statement can have committed a part of the batch
            foreach ($deferred as [$handler, $items]) {
                $handler(array_values($items));
            }
        }
    }

    /**
     * @internal
     */
    public static function isActive(): bool
    {
        return self::$active;
    }

    /**
     * @internal
     */
    public static function markTransactionAsLost(): void
    {
        self::$isTransactionLost = self::$active;
    }

    /**
     * Throws if a deadlock or a DDL statement has ended the transaction, also when the callback or a listener has caught
     * the exception. Each statement of another element would be committed at once.
     *
     * @internal
     */
    public static function assertTransaction(): void
    {
        if (!self::$active) {
            return;
        }

        $db = Db::get();
        if (!self::$isTransactionLost && $db->getTransactionNestingLevel() === self::$transactionLevel) {
            try {
                // only the server knows whether the transaction still exists
                $db->releaseSavepoint(self::SAVEPOINT);
                $db->createSavepoint(self::SAVEPOINT);
            } catch (DriverException) {
                self::$isTransactionLost = true;
            }
        }

        if (self::$isTransactionLost) {
            throw new LogicException('The save batch has lost its transaction, for example in a deadlock. Repeat the whole batch.');
        }
    }

    /**
     * @internal
     */
    public static function assertNoFileChange(): void
    {
        if (self::$active) {
            throw new LogicException('A save batch cannot delete or move an asset or give it new data, because its file would be lost if the batch fails.');
        }
    }

    /**
     * Hands all items of a name to the handler once at the end of the batch. Returns false if there is no batch.
     *
     * @internal
     *
     * @param list<int|string> $items
     * @param Closure(list<int|string>): mixed $handler
     */
    public static function defer(string $name, array $items, Closure $handler): bool
    {
        if (self::$active) {
            self::$deferred[$name] ??= [$handler, []];
            self::$deferred[$name][1] += array_combine($items, $items);
        }

        return self::$active;
    }
}
