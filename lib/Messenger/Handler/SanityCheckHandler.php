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

namespace OpenDxp\Messenger\Handler;

use Exception;
use OpenDxp\Db;
use OpenDxp\Db\Helper;
use OpenDxp\Messenger\SanityCheckMessage;
use OpenDxp\Model\Asset;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\Document\PageSnippet;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Model\Element\Service;
use Symfony\Component\Messenger\Handler\Acknowledger;
use Symfony\Component\Messenger\Handler\BatchHandlerInterface;
use Symfony\Component\Messenger\Handler\BatchHandlerTrait;
use Throwable;

/**
 * @internal
 */
class SanityCheckHandler implements BatchHandlerInterface
{
    use BatchHandlerTrait;
    use HandlerHelperTrait;

    public function __invoke(SanityCheckMessage $message, ?Acknowledger $ack = null): mixed
    {
        return $this->handle($message, $ack);
    }

    private function process(array $jobs): void
    {
        $jobs = $this->filterUnique($jobs, static fn (SanityCheckMessage $message) => $message->getType() . '-' . $message->getId());

        foreach ($jobs as [$message, $ack]) {
            try {
                Helper::transactional(Db::get(), function () use ($message): void {
                    $this->lockElement($message);

                    $element = Service::getElementById($message->getType(), $message->getId(), ['force' => true]);
                    if ($element) {
                        $this->performSanityCheck($element);
                    }
                });

                $ack->ack($message);
            } catch (Throwable $e) {
                $ack->nack($e);
            }
        }
    }

    /**
     * Locks the element row before the transaction reads anything else.
     *
     * A concurrent save waits for the lock, so the sanity check does not overwrite it. A plain read before the lock
     * would start the transaction snapshot too early, and the sanity check would load outdated data.
     */
    private function lockElement(SanityCheckMessage $message): void
    {
        $table = match ($message->getType()) {
            'asset' => 'assets',
            'document' => 'documents',
            'object' => 'objects',
            default => null,
        };

        if ($table !== null) {
            Db::get()->fetchOne(sprintf('SELECT id FROM %s WHERE id = ? FOR UPDATE', $table), [$message->getId()]);
        }
    }

    /**
     * @throws Exception
     */
    private function performSanityCheck(ElementInterface $element): void
    {
        if (!$element instanceof PageSnippet && !$element instanceof Concrete && !$element instanceof Asset) {
            return;
        }
        $latestNotPublishedVersion = null;

        if (($latestVersion = $element->getLatestVersion()) && ($latestVersion->getDate() > $element->getModificationDate() || $latestVersion->getVersionCount() > $element->getVersionCount())) {
            $latestNotPublishedVersion = $latestVersion;
        }

        $element->setUserModification(0);
        $element->save(['versionNote' => 'Sanity Check']);

        if ($latestNotPublishedVersion) {
            // we have to make sure that the previous unpublished version is on top of the list again
            // otherwise we will get wrong data in editmode
            $latestNotPublishedVersionCount = $element->getVersionCount() + 1;
            $latestNotPublishedVersion->setVersionCount($latestNotPublishedVersionCount);
            $latestNotPublishedVersion->setNote('Sanity Check');
            $latestNotPublishedVersion->save();
        }
    }
}
