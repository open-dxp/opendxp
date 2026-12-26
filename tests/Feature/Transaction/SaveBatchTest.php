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

namespace OpenDxp\Tests\Feature\Transaction;

use Closure;
use Doctrine\DBAL\Exception\DeadlockException;
use LogicException;
use OpenDxp;
use OpenDxp\Cache;
use OpenDxp\Db;
use OpenDxp\Event\VersionEvents;
use OpenDxp\Model\Asset;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\Element\SaveBatch;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tests\Factory\TestPlainObjectFactory;
use OpenDxp\Tests\Value\TransactionOutcome;
use OpenDxp\Tool\Storage;
use RuntimeException;

function isCommitted(int $id): bool
{
    $db = createConnection();
    $isCommitted = $db->fetchOne('SELECT id FROM objects WHERE id = ?', [$id]) !== false;
    $db->close();

    return $isCommitted;
}

function failFirstBatchVersion(Closure $failure): void
{
    $isFirst = true;
    OpenDxp::getEventDispatcher()->addListener(
        VersionEvents::PRE_SAVE,
        static function () use (&$isFirst, $failure): void {
            if ($isFirst) {
                $isFirst = false;
                $failure();
            }
        },
    );
}

beforeEach(function () {
    createDeadlockRows();
});

it('commits all elements of a batch at its end', function () {
    [$ids, $duringBatch] = SaveBatch::run(static function (): array {
        $createOne = static fn (): int => TestPlainObjectFactory::createOne()->getId();
        // a batch within a batch belongs to the outer one
        $ids = [$createOne(), SaveBatch::run($createOne)];

        return [$ids, array_map(isCommitted(...), $ids)];
    });

    expect($duringBatch)->toBe([false, false])
        ->and(array_map(isCommitted(...), $ids))->toBe([true, true])
        ->and(Db::get()->getTransactionNestingLevel())->toBe(0);
});

it('saves no element of a batch that fails', function () {
    $id = null;

    $save = static function () use (&$id): void {
        SaveBatch::run(static function () use (&$id): void {
            $id = TestPlainObjectFactory::createOne()->getId();

            throw new RuntimeException('The import fails.');
        });
    };

    expect($save)->toThrow(RuntimeException::class, 'The import fails.')
        ->and(isCommitted($id))->toBeFalse()
        ->and(DataObject::getById($id))->toBeNull()
        ->and(SaveBatch::isActive())->toBeFalse()
        ->and(Db::get()->getTransactionNestingLevel())->toBe(0);
});

it('keeps the other elements when the callback catches the exception of one', function (bool $hasSavepoints) {
    Db::get()->setNestTransactionsWithSavepoints($hasSavepoints);

    [$first, $second, $exception] = SaveBatch::run(static function (): array {
        $first = TestPlainObjectFactory::createOne();
        failFirstBatchVersion(static fn () => throw new RuntimeException('This element fails.'));
        $exception = findException($first->save(...));

        return [$first->getId(), TestPlainObjectFactory::createOne()->getId(), $exception];
    });

    expect($exception)->toBe(RuntimeException::class)
        ->and(isCommitted($first))->toBeTrue()
        ->and(isCommitted($second))->toBeTrue()
        ->and(Db::get()->getNestTransactionsWithSavepoints())->toBe($hasSavepoints);
})->with([
    'with savepoints' => true,
    'without savepoints' => false,
]);

it('saves nothing after a deadlock that the callback has caught', function (bool $isInSave) {
    $object = TestPlainObjectFactory::createOne();
    $versionCount = $object->getVersionCount();

    $outcome = runIntoDeadlock(static function () use ($object, $isInSave): TransactionOutcome {
        $object = Elements::refresh($object);
        if ($isInSave) {
            failFirstBatchVersion(writeIntoDeadlock(...));
        }

        return new TransactionOutcome(
            exception: findException(static fn () => SaveBatch::run(static function () use ($object, $isInSave): void {
                expect(findException($isInSave ? $object->save(...) : writeIntoDeadlock(...)))->toBe(DeadlockException::class)
                    ->and(findException($object->save(...)))->toBe(LogicException::class)
                    ->and(findException($object->save(...)))->toBe(LogicException::class);
            })),
            level: Db::get()->getTransactionNestingLevel(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: LogicException::class, level: 0))
        ->and((int) Db::get()->fetchOne('SELECT versionCount FROM objects WHERE id = ?', [$object->getId()]))->toBe($versionCount);
})->with([
    'in the save of an element' => true,
    'outside of an element' => false,
]);

it('fails after a deadlock at the end of a batch that the callback has caught', function () {
    $outcome = runIntoDeadlock(static fn (): TransactionOutcome => new TransactionOutcome(
        exception: findException(static fn () => SaveBatch::run(static fn () => findException(writeIntoDeadlock(...)))),
        level: Db::get()->getTransactionNestingLevel(),
    ));

    expect($outcome)->toEqual(new TransactionOutcome(exception: LogicException::class, level: 0));
});

it('does not read outdated cache entries during a batch', function () {
    $tag = 'save_batch_tag';
    $pool = Container::get('opendxp.cache.pool');
    $pool->save($pool->getItem('save_batch_test')->set('old')->tag([$tag]));
    $pool->save($pool->getItem('save_batch_other')->set('current')->tag(['other']));

    $duringBatch = SaveBatch::run(static function () use ($tag): array {
        $before = Cache::load('save_batch_test');
        Cache::clearTag($tag);
        $after = Cache::load('save_batch_test');
        Cache::prefetch(['save_batch_test']);

        return [$before, $after, Cache::load('save_batch_test'), Cache::load('save_batch_other')];
    });

    expect($duringBatch)->toBe(['old', false, false, 'current']);
});

it('clears the cache after the commit and does not block it before', function () {
    $object = TestPlainObjectFactory::createOne();
    $pool = Container::get('opendxp.cache.pool');
    $db = createConnection();
    $db->executeStatement('SET innodb_lock_wait_timeout = 1');

    $exception = SaveBatch::run(static function () use ($object, $pool, $db): ?string {
        $object->save();
        $exception = findException(static fn () => $db->fetchAllAssociative('SELECT item_id FROM cache_items FOR UPDATE'));
        // as another process does, which still reads the old data
        $pool->save($pool->getItem('save_batch_test')->set('old')->tag(['object_' . $object->getId()]));

        return $exception;
    });
    $db->close();

    expect($exception)->toBeNull()
        ->and($pool->getItem('save_batch_test')->isHit())->toBeFalse();
});

it('refuses to change files that a failed batch cannot bring back', function (Closure $change) {
    $asset = AssetImageFactory::createOne();
    $path = $asset->getRealFullPath();

    expect(static fn () => SaveBatch::run(static fn () => $change($asset)))->toThrow(LogicException::class)
        ->and(Storage::get('asset')->fileExists($path))->toBeTrue()
        ->and((int) Db::get()->fetchOne('SELECT id FROM assets WHERE CONCAT(path, filename) = ?', [$path]))->toBe($asset->getId());
})->with([
    'deleted' => [static fn (Asset $asset) => $asset->delete()],
    'renamed' => [static fn (Asset $asset) => $asset->setFilename('renamed.gif')->save()],
    'with new data' => [static fn (Asset $asset) => $asset->setData('new')->save()],
]);

it('adds an asset and changes the metadata of another in a batch', function () {
    $asset = AssetImageFactory::createOne();

    $added = SaveBatch::run(static function () use ($asset): Asset {
        $asset->addMetadata('title', 'input', 'new title')->save();

        return AssetImageFactory::createOne();
    });

    expect(Elements::refresh($asset)->getMetadata('title'))->toBe('new title')
        ->and(Storage::get('asset')->fileExists($added->getRealFullPath()))->toBeTrue();
});
