<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Feature\Element;

use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

it('keeps its index when an older version is published', function (string $factory) {
    $element = $factory::createOne(['index' => 1]);
    $version = $element->saveVersion();
    $element->saveIndex(5);
    Elements::refresh($element);

    $version
        ->loadData()
        ->save();

    expect(Elements::refresh($element)->getIndex())->toBe(5);
})->with([
    'a document' => [DocumentPageFactory::class],
    'an object' => [TestFieldTypesFactory::class],
]);
