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

namespace OpenDxp\Tests\Feature\Search;

use OpenDxp;
use OpenDxp\Bundle\SimpleBackendSearchBundle\Event\Model\SearchBackendEvent;
use OpenDxp\Bundle\SimpleBackendSearchBundle\Event\SearchBackendEvents;
use OpenDxp\Bundle\SimpleBackendSearchBundle\EventListener\SearchBackendListener;
use OpenDxp\Bundle\SimpleBackendSearchBundle\Message\SearchBackendMessage;
use OpenDxp\Bundle\SimpleBackendSearchBundle\MessageHandler\SearchBackendHandler;
use OpenDxp\Db;
use OpenDxp\Event\Model\DataObjectEvent;
use OpenDxp\Model\DataObject\AbstractObject;
use OpenDxp\Model\Element\SaveBatch;
use OpenDxp\Tests\Factory\TestPlainObjectFactory;
use RuntimeException;
use Symfony\Component\Messenger\Handler\Acknowledger;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\TraceableMessageBus;
use Throwable;

/**
 * @return list<int>
 */
function indexedIds(AbstractObject ...$objects): array
{
    return array_values(array_filter(
        array_map(static fn (AbstractObject $object): int => $object->getId(), $objects),
        static fn (int $id): bool => Db::get()->fetchOne('SELECT id FROM search_backend_data WHERE id = ? AND maintype = "object"', [$id]) !== false,
    ));
}

/**
 * Handles the messages as a worker does and returns the error of each message.
 *
 * @return list<Throwable|null>
 */
function handleSearchMessages(SearchBackendMessage ...$messages): array
{
    $handler = new SearchBackendHandler();
    $acks = [];
    foreach ($messages as $message) {
        $acks[] = $ack = new Acknowledger(SearchBackendHandler::class);
        $handler($message, $ack);
    }
    $handler->flush(true);

    return array_map(static fn (Acknowledger $ack): ?Throwable => $ack->getError(), $acks);
}

beforeEach(function () {
    $this->objects = TestPlainObjectFactory::createMany(3);
    $this->forgetAfterwards(...$this->objects);
    Db::get()->executeStatement('DELETE FROM search_backend_data');
});

it('indexes the elements of single and batch messages', function () {
    [$first, $second, $third] = $this->objects;

    $errors = handleSearchMessages(
        new SearchBackendMessage('object', $first->getId()),
        new SearchBackendMessage('object', $second->getId(), [$third->getId(), PHP_INT_MAX]),
    );

    expect($errors)->toBe([null, null])
        ->and(indexedIds(...$this->objects))->toHaveCount(3);
});

it('indexes the other elements when one fails', function (bool $inOneMessage) {
    $ids = array_map(static fn (AbstractObject $object): int => $object->getId(), $this->objects);
    OpenDxp::getEventDispatcher()->addListener(SearchBackendEvents::PRE_SAVE, static function (SearchBackendEvent $event) use ($ids): void {
        if ($event->getData()->getId()->getId() === $ids[1]) {
            throw new RuntimeException('This element cannot be indexed.');
        }
    });

    $errors = handleSearchMessages(...$inOneMessage
        ? [new SearchBackendMessage('object', $ids[0], [$ids[1], $ids[2]])]
        : array_map(static fn (int $id): SearchBackendMessage => new SearchBackendMessage('object', $id), $ids));

    expect(array_map(static fn (?Throwable $error): bool => $error instanceof RuntimeException, $errors))
        ->toBe($inOneMessage ? [true] : [false, true, false])
        ->and(indexedIds(...$this->objects))->toBe([$ids[0], $ids[2]]);
})->with([
    'in one message' => true,
    'in single messages' => false,
]);

it('indexes at once when the messages together hold 50 elements', function () {
    $handler = new SearchBackendHandler();
    $ack = new Acknowledger(SearchBackendHandler::class);
    $missing = range(PHP_INT_MAX - 48, PHP_INT_MAX);

    $handler(new SearchBackendMessage('object', $this->objects[0]->getId(), $missing), $ack);

    expect($ack->isAcknowledged())->toBeTrue()
        ->and(indexedIds($this->objects[0]))->toHaveCount(1);
});

it('does not block another worker that adds an element', function () {
    [$first, $second] = $this->objects;
    $db = createConnection();
    $db->executeStatement('SET innodb_lock_wait_timeout = 1');

    $inserted = SaveBatch::run(static function () use ($first, $second, $db): int|string {
        index($first);

        return $db->insert('search_backend_data', [
            'id' => $second->getId(),
            'maintype' => 'object',
        ]);
    });
    $db->close();

    expect($inserted)->toBe(1);
});

it('sends one message for all elements of a save batch after the commit', function () {
    $bus = new TraceableMessageBus(new MessageBus());
    $listener = new SearchBackendListener($bus);
    $ids = array_map(static fn (AbstractObject $object): int => $object->getId(), $this->objects);

    $duringBatch = SaveBatch::run(function () use ($listener, $bus): int {
        foreach ([...$this->objects, $this->objects[0]] as $object) {
            $listener->onPostAddUpdateElement(new DataObjectEvent($object));
        }

        return count($bus->getDispatchedMessages());
    });

    expect($duringBatch)->toBe(0)
        ->and(array_column($bus->getDispatchedMessages(), 'message'))->toEqual([new SearchBackendMessage('object', $ids[0], [$ids[1], $ids[2]])]);
});
