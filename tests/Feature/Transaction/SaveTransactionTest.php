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
use OpenDxp\Event\VersionEvents;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Model\Element\Tag;
use OpenDxp\Model\User;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\TagFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\Tests\Factory\TestPlainObjectFactory;
use OpenDxp\Tests\Value\TransactionOutcome;

beforeEach(function () {
    createDeadlockRows();
});

dataset('new elements', [
    'a data object' => [fn (): ElementInterface => TestPlainObjectFactory::createOne()],
    'a page' => [fn (): ElementInterface => DocumentPageFactory::createOne()],
    'an asset' => [fn (): ElementInterface => AssetImageFactory::createOne()],
]);

it('starts the save of its own transaction again after a deadlock', function (ElementInterface $element) {
    $outcome = runIntoDeadlock(static function () use ($element): TransactionOutcome {
        // The process opens a connection of its own, and a model keeps the connection it was loaded with.
        $element = Elements::refresh($element);
        $saves = failFirstVersionSave(writeIntoDeadlock(...));

        return new TransactionOutcome(
            exception: findException($element->save(...)),
            level: Db::get()->getTransactionNestingLevel(),
            saves: $saves(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: null, level: 0, saves: 2));
})->with('new elements');

it('leaves a deadlock in the save to the owner of the transaction', function (
    ElementInterface $element,
    bool $hasSavepoints,
) {
    $outcome = runIntoDeadlock(static function () use ($element, $hasSavepoints): TransactionOutcome {
        $element = Elements::refresh($element);
        useSavepoints($hasSavepoints);
        $saves = failFirstVersionSave(writeIntoDeadlock(...));
        Db::get()->beginTransaction();

        return new TransactionOutcome(
            exception: findException($element->save(...)),
            level: Db::get()->getTransactionNestingLevel(),
            saves: $saves(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 1, saves: 1));
})->with('new elements')->with([
    'with savepoints' => true,
    'without savepoints' => false,
]);

it('leaves a deadlock in the save of a user or a tag to the owner of the transaction', function (
    User|Tag $model,
    string $table,
) {
    $lock = sprintf('UPDATE %s SET name = name WHERE id = %d', $table, $model->getId());

    $outcome = runIntoDeadlock(static function () use ($model): TransactionOutcome {
        $model = $model::getById((int) $model->getId());
        Db::get()->beginTransaction();
        lockDeadlockRow();

        return new TransactionOutcome(
            exception: findException($model->save(...)),
            level: Db::get()->getTransactionNestingLevel(),
        );
    }, $lock);

    expect($outcome)->toEqual(new TransactionOutcome(exception: DeadlockException::class, level: 1));
})->with([
    'a user' => [fn (): User => UserFactory::createOne(), 'users'],
    'a tag' => [fn (): Tag => TagFactory::createOne(), 'tags'],
]);

it('starts the save of a data object again after a lock wait timeout in the transaction of the owner', function () {
    $object = TestPlainObjectFactory::createOne();

    $outcome = runIntoLockWaitTimeout(static function () use ($object): TransactionOutcome {
        $object = Elements::refresh($object);
        useSavepoints(true);
        $saves = failFirstVersionSave(writeLockedRow(...));
        Db::get()->beginTransaction();

        return new TransactionOutcome(
            exception: findException($object->save(...)),
            level: Db::get()->getTransactionNestingLevel(),
            saves: $saves(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: null, level: 1, saves: 2));
});

it('leaves a lock wait timeout to the owner of the transaction without savepoints', function () {
    $object = TestPlainObjectFactory::createOne();

    $outcome = runIntoLockWaitTimeout(static function () use ($object): TransactionOutcome {
        $object = Elements::refresh($object);
        useSavepoints(false);
        $saves = failFirstVersionSave(writeLockedRow(...));
        Db::get()->beginTransaction();

        return new TransactionOutcome(
            exception: findException($object->save(...)),
            level: Db::get()->getTransactionNestingLevel(),
            saves: $saves(),
        );
    });

    expect($outcome)->toEqual(new TransactionOutcome(exception: LockWaitTimeoutException::class, level: 1, saves: 1));
});

it('restores the transaction level after an error in the save', function (ElementInterface $element) {
    OpenDxp::getEventDispatcher()->addListener(VersionEvents::PRE_SAVE, static function (): void {
        throw new Error('The listener failed.');
    });

    expect(fn () => $element->save())->toThrow(Error::class, 'The listener failed.')
        ->and(Db::get()->getTransactionNestingLevel())
        ->toBe(0);
})->with('new elements');

it('throws a deadlock in the delete of a grandchild and restores the transaction level', function (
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
