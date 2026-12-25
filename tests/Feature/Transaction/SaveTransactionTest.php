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
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use OpenDxp\Db;
use OpenDxp\Event\AssetEvents;
use OpenDxp\Event\DataObjectEvents;
use OpenDxp\Event\DocumentEvents;
use OpenDxp\Event\NotificationEvents;
use OpenDxp\Event\VersionEvents;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Model\Element\Tag;
use OpenDxp\Model\Notification\Service\NotificationService;
use OpenDxp\Model\User;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AbstractElementFactory;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\TagFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tests\Factory\TestPlainObjectFactory;
use OpenDxp\Tests\Value\TransactionOutcome;

/**
 * Runs $failure during the first version save and returns a counter of all version saves.
 *
 * @return Closure(): int
 */
function failFirstVersionSave(Closure $failure): Closure
{
    $versionSaves = 0;
    OpenDxp::getEventDispatcher()->addListener(
        VersionEvents::PRE_SAVE,
        static function () use (&$versionSaves, $failure): void {
            if (++$versionSaves === 1) {
                $failure();
            }
        },
    );

    return static function () use (&$versionSaves): int {
        return $versionSaves;
    };
}

function createGrandparent(AbstractElementFactory $parents, AbstractElementFactory $children): ElementInterface
{
    $grandparent = $parents->create();
    $parent = $parents->withParent($grandparent)->create();
    $children->withParent($parent)->create();

    return $grandparent;
}

beforeEach(function () {
    createDeadlockRows();
});

dataset('new elements', [
    'a data object' => [fn (): ElementInterface => TestPlainObjectFactory::createOne()],
    'a page' => [fn (): ElementInterface => DocumentPageFactory::createOne()],
    'an asset' => [fn (): ElementInterface => AssetImageFactory::createOne()],
]);

it('retries saving an element after a deadlock in its own transaction', function (ElementInterface $element) {
    $outcome = runIntoDeadlock(static function () use ($element): TransactionOutcome {
        // Models loaded by the test keep its connection, so the process loads its own.
        $element = Elements::refresh($element);
        $versionSaves = failFirstVersionSave(writeIntoDeadlock(...));

        return new TransactionOutcome(
            exception: findException($element->save(...)),
            level: Db::get()->getTransactionNestingLevel(),
            versionSaves: $versionSaves(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: null, level: 0, versionSaves: 2));
})->with('new elements');

it('throws a deadlock while saving an element in an outer transaction', function (
    ElementInterface $element,
    bool $hasSavepoints,
) {
    $outcome = runIntoDeadlock(static function () use ($element, $hasSavepoints): TransactionOutcome {
        $element = Elements::refresh($element);
        Db::get()->setNestTransactionsWithSavepoints($hasSavepoints);
        $versionSaves = failFirstVersionSave(writeIntoDeadlock(...));
        Db::get()->beginTransaction();

        return new TransactionOutcome(
            exception: findException($element->save(...)),
            level: Db::get()->getTransactionNestingLevel(),
            versionSaves: $versionSaves(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 1, versionSaves: 1));
})->with('new elements')->with([
    'with savepoints' => true,
    'without savepoints' => false,
]);

it('throws a deadlock while saving a user or tag in an outer transaction', function (User|Tag $model, string $table) {
    $outcome = runIntoDeadlock(
        static function () use ($model): TransactionOutcome {
            $model = $model::getById((int) $model->getId());
            Db::get()->beginTransaction();
            writeVictimRow();

            return new TransactionOutcome(
                exception: findException($model->save(...)),
                level: Db::get()->getTransactionNestingLevel(),
            );
        },
        sprintf('UPDATE %s SET name = name WHERE id = %d', $table, $model->getId()),
    );

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 1));
})->with([
    'a user' => [fn (): User => UserFactory::createOne(), 'users'],
    'a tag' => [fn (): Tag => TagFactory::createOne(), 'tags'],
]);

it('throws a deadlock while sending a notification in an outer transaction', function () {
    $user = UserFactory::createOne();

    $outcome = runIntoDeadlock(static function () use ($user): TransactionOutcome {
        Db::get()->setNestTransactionsWithSavepoints(true);
        OpenDxp::getEventDispatcher()->addListener(NotificationEvents::PRE_SAVE, writeIntoDeadlock(...));
        Db::get()->beginTransaction();
        $send = static fn () => Container::get(NotificationService::class)
            ->sendToUser($user->getId(), $user->getId(), 'Title', 'Message');

        return new TransactionOutcome(
            exception: findException($send),
            level: Db::get()->getTransactionNestingLevel(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 1));
});

it('retries saving a data object after a lock wait timeout in an outer transaction', function () {
    $object = TestPlainObjectFactory::createOne();
    $holder = holdRow('deadlock_rows', 2);

    Db::get()->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
    Db::get()->setNestTransactionsWithSavepoints(true);

    $versionSaves = failFirstVersionSave(writeHeldRow(...));
    Db::get()->beginTransaction();

    $object->save();

    expect(Db::get()->getTransactionNestingLevel())->toBe(1)
        ->and($versionSaves())->toBe(2);

    // PHP frees the connection late, until then it keeps the row locked for the next test.
    $holder->close();
});

it('throws a lock wait timeout while saving a data object in an outer transaction without savepoints', function () {
    $object = TestPlainObjectFactory::createOne();
    $holder = holdRow('deadlock_rows', 2);

    Db::get()->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
    Db::get()->setNestTransactionsWithSavepoints(false);

    $versionSaves = failFirstVersionSave(writeHeldRow(...));
    Db::get()->beginTransaction();

    expect(fn () => $object->save())->toThrow(LockWaitTimeoutException::class)
        ->and(Db::get()->getTransactionNestingLevel())->toBe(1)
        ->and($versionSaves())->toBe(1);

    // PHP frees the connection late, until then it keeps the row locked for the next test.
    $holder->close();
});

it('saves an element after a lost connection kept the rollback-only mark', function () {
    $object = TestPlainObjectFactory::createOne();
    $db = Db::get();
    $db->setNestTransactionsWithSavepoints(false);

    $db->beginTransaction();
    $db->beginTransaction();
    $db->rollBack();
    createConnection()->executeStatement(sprintf('KILL %d', $db->fetchOne('SELECT CONNECTION_ID()')));
    findException($db->rollBack(...));
    findException($object->save(...));

    $exception = findException($object->save(...));

    expect($exception)->toBeNull();
});

it('restores the transaction level when a listener fails while saving', function (ElementInterface $element) {
    OpenDxp::getEventDispatcher()->addListener(VersionEvents::PRE_SAVE, static function (): void {
        throw new Error('The listener failed.');
    });

    expect(fn () => $element->save())->toThrow(Error::class, 'The listener failed.')
        ->and(Db::get()->getTransactionNestingLevel())
        ->toBe(0);
})->with('new elements');

it('throws a deadlock while deleting a grandchild and restores the transaction level', function (
    ElementInterface $grandparent,
    string $preDelete,
) {
    $outcome = runIntoDeadlock(static function () use ($grandparent, $preDelete): TransactionOutcome {
        $grandparent = Elements::refresh($grandparent);
        $deletes = 0;
        OpenDxp::getEventDispatcher()->addListener($preDelete, static function () use (&$deletes): void {
            if (++$deletes === 3) {
                writeIntoDeadlock();
            }
        });

        return new TransactionOutcome(
            exception: findException($grandparent->delete(...)),
            level: Db::get()->getTransactionNestingLevel(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 0));
})->with([
    'a document' => [
        fn (): ElementInterface => createGrandparent(DocumentPageFactory::new(), DocumentPageFactory::new()),
        DocumentEvents::PRE_DELETE,
    ],
    'an asset' => [
        fn (): ElementInterface => createGrandparent(AssetFolderFactory::new(), AssetImageFactory::new()),
        AssetEvents::PRE_DELETE,
    ],
    'a data object' => [
        fn (): ElementInterface => createGrandparent(TestPlainObjectFactory::new(), TestPlainObjectFactory::new()),
        DataObjectEvents::PRE_DELETE,
    ],
]);
