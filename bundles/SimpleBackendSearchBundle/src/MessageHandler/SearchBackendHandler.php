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

namespace OpenDxp\Bundle\SimpleBackendSearchBundle\MessageHandler;

use OpenDxp\Bundle\SimpleBackendSearchBundle\Message\SearchBackendMessage;
use OpenDxp\Bundle\SimpleBackendSearchBundle\Model\Search\Backend\Data;
use OpenDxp\Db;
use OpenDxp\Db\Helper;
use OpenDxp\Logger;
use OpenDxp\Messenger\Handler\HandlerHelperTrait;
use OpenDxp\Model\Element;
use Symfony\Component\Messenger\Handler\Acknowledger;
use Symfony\Component\Messenger\Handler\BatchHandlerInterface;
use Symfony\Component\Messenger\Handler\BatchHandlerTrait;
use Throwable;

/**
 * @internal
 */
class SearchBackendHandler implements BatchHandlerInterface
{
    use BatchHandlerTrait;
    use HandlerHelperTrait;

    public function __invoke(SearchBackendMessage $message, ?Acknowledger $ack = null): mixed
    {
        return $this->handle($message, $ack);
    }

    private function process(array $jobs): void
    {
        $jobs = $this->filterUnique($jobs, static fn (SearchBackendMessage $message) => $message->getType() . '-' . implode(',', $message->getIds()));

        try {
            Helper::transactional(Db::get(), function () use ($jobs): void {
                foreach ($jobs as [$message]) {
                    foreach ($message->getIds() as $id) {
                        $this->index($message->getType(), $id);
                    }
                }
            });
        } catch (Throwable $e) {
            Logger::warn('Indexing the elements one by one, because indexing them together failed: ' . $e->getMessage());
            $this->indexOneByOne($jobs);

            return;
        }

        foreach ($jobs as [$message, $ack]) {
            $ack->ack($message);
        }
    }

    private function indexOneByOne(array $jobs): void
    {
        /**
         * @var SearchBackendMessage $message
         * @var Acknowledger $ack
         */
        foreach ($jobs as [$message, $ack]) {
            $error = null;
            foreach ($message->getIds() as $id) {
                try {
                    $this->index($message->getType(), $id);
                } catch (Throwable $e) {
                    $error = $e;
                }
            }

            $error ? $ack->nack($error) : $ack->ack($message);
        }
    }

    private function index(string $type, int $id): void
    {
        $element = Element\Service::getElementById($type, $id);
        if (!$element instanceof Element\ElementInterface) {
            return;
        }

        $searchEntry = Data::getForElement($element);
        if ($searchEntry->getId() instanceof Data\Id) {
            $searchEntry->setDataFromElement($element);
        } else {
            $searchEntry = new Data($element);
        }
        $searchEntry->save();
    }

    private function shouldFlush(): bool
    {
        return 50 <= array_sum(array_map(static fn (array $job): int => count($job[0]->getIds()), $this->jobs));
    }
}
