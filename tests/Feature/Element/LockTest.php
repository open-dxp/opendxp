<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Feature\Element;

use OpenDxp\Model\Element\Service;
use OpenDxp\Test\Elements;

it('keeps its lock when an older version is published', function (
    string $factory,
    string $type,
    ?string $before,
    ?string $now,
) {
    $element = $factory::createOne(['locked' => $before]);
    $version = $element->saveVersion();
    Elements::refresh($element)
        ->setLocked($now)
        ->save();

    $version
        ->loadData()
        ->save();

    expect(Elements::refresh($element)->getLocked())->toBe($now);
})->with('element types')->with([
    'locked since' => [null, 'self'],
    'unlocked since' => ['self', null],
]);

it('keeps its lock when an open draft is published', function (string $factory, string $type) {
    $element = $factory::createOne();
    Service::saveElementToSession($element, 'session');
    Elements::refresh($element)
        ->setLocked('self')
        ->save();

    Service::getElementFromSession($type, $element->getId(), 'session')->save();

    expect(Elements::refresh($element)->getLocked())->toBe('self');
})->with('element types');
