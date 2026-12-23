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

use OpenDxp\Event\AssetEvents;
use OpenDxp\Event\DataObjectEvents;
use OpenDxp\Event\DocumentEvents;
use OpenDxp\Event\Model\ElementEventInterface;
use OpenDxp\Messenger\Handler\SanityCheckHandler;
use OpenDxp\Messenger\SanityCheckMessage;
use OpenDxp\Model\Element\ElementInterface;
use OpenDxp\Model\Element\Service;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tests\Factory\TestPlainObjectFactory;

it('locks the element row from loading until saving in a sanity check', function (
    ElementInterface $element,
    string $table,
    string $postLoad,
    string $preUpdate,
) {
    $isLocked = [];
    foreach ([$postLoad, $preUpdate] as $eventName) {
        OpenDxp::getEventDispatcher()->addListener(
            $eventName,
            static function (ElementEventInterface $event) use (&$isLocked, $element, $table, $eventName): void {
                if ($event->getElement()->getId() === $element->getId()) {
                    $isLocked[$eventName] = isRowLocked(createConnection(), $table, $element->getId());
                }
            },
        );
    }

    Container::get(SanityCheckHandler::class)(
        new SanityCheckMessage(Service::getElementType($element), $element->getId()),
    );

    // A concurrent save locks the same row before it writes, so it waits for the sanity check.
    expect($isLocked)->toBe([$postLoad => true, $preUpdate => true]);
})->with([
    'an object' => [
        fn (): ElementInterface => TestPlainObjectFactory::createOne(),
        'objects',
        DataObjectEvents::POST_LOAD,
        DataObjectEvents::PRE_UPDATE,
    ],
    'a page' => [
        fn (): ElementInterface => DocumentPageFactory::createOne(),
        'documents',
        DocumentEvents::POST_LOAD,
        DocumentEvents::PRE_UPDATE,
    ],
    'an image' => [
        fn (): ElementInterface => AssetImageFactory::createOne(),
        'assets',
        AssetEvents::POST_LOAD,
        AssetEvents::PRE_UPDATE,
    ],
]);
