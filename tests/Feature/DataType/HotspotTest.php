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

namespace OpenDxp\Tests\Feature\DataType;

use __PHP_Incomplete_Class;
use Closure;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Hotspotimage as HotspotimageDefinition;
use OpenDxp\Model\DataObject\Data\BlockElement;
use OpenDxp\Model\DataObject\Data\Hotspotimage;
use OpenDxp\Model\DataObject\TestCategory;
use OpenDxp\Model\Element\Data\MarkerHotspotItem;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\TestCategoryFactory;
use OpenDxp\Test\Factory\TestGuideFactory;
use OpenDxp\Tool\SerializationScope;
use stdClass;

/**
 * Returns the stored hotspot column of an image with the given marker.
 */
function storedHotspots(array $marker): string
{
    $definition = (new HotspotimageDefinition())->setName('image');
    $image = new Hotspotimage(
        AssetImageFactory::createOne(),
        [],
        [$marker],
    );

    return $definition->getDataForResource($image)['image__hotspots'];
}

/**
 * Returns the stored form of a block with one step. Its image holds a marker with the given item.
 */
function storedImageStepWith(array|MarkerHotspotItem $item): string
{
    $image = [
        'marker' => [markerWith($item)],
        'hotspots' => [],
        'crop' => [],
        'image' => [
            'type' => 'asset',
            'id' => AssetImageFactory::createOne()->getId(),
        ],
    ];
    $step = [
        'name' => 'image',
        'type' => 'hotspotimage',
        'data' => $image,
    ];

    return serialize([['image' => $step]]);
}

it('holds an element set through array access in a marker item as ID', function () {
    $category = TestCategoryFactory::createOne();
    $item = new MarkerHotspotItem([
        'name' => 'category',
        'type' => 'object',
    ]);

    $item['value'] = $category;

    expect($item->getValue())->toBe($category->getId());
});

it('stores an element in a marker by ID', function (Closure $createItem) {
    $category = TestCategoryFactory::createOne();

    $stored = storedHotspots(markerWith($createItem($category)));

    expect($stored)->toContain(sprintf('s:5:"value";i:%d;', $category->getId()));
})->with([
    'a marker item' => [
        fn (TestCategory $category): MarkerHotspotItem => new MarkerHotspotItem(itemHolding($category)),
    ],
    'a plain marker array' => [fn (TestCategory $category): array => itemHolding($category)],
]);

it('returns a marker value of a disallowed class as __PHP_Incomplete_Class', function () {
    $definition = (new HotspotimageDefinition())->setName('image');
    $item = [
        'name' => 'category',
        'type' => 'object',
        'value' => new stdClass(),
    ];
    $stored = [
        'image__image' => AssetImageFactory::createOne()->getId(),
        'image__hotspots' => serialize(['marker' => [markerWith($item)]]),
    ];

    $loaded = $definition->getDataFromResource($stored);

    expect($loaded->getMarker()[0]['data'][0]['value'])->toBeInstanceOf(__PHP_Incomplete_Class::class);
});

it('keeps the stored format of marker items', function () {
    $stored = file_get_contents(__DIR__ . '/../../Fixtures/hotspots/markers.txt');

    $hotspots = unserialize($stored, ['allowed_classes' => [MarkerHotspotItem::class]]);

    expect(serialize($hotspots))->toBe($stored);
});

it('reports the element class in a plain block marker array and keeps the element', function () {
    $category = TestCategoryFactory::createOne();
    $guide = TestGuideFactory::createOne();
    $stored = storedImageStepWith(itemHolding($category));
    $loaded = null;

    $deprecations = deprecationsTriggeredBy(function () use ($guide, $stored, &$loaded) {
        $loaded = loadedSteps($guide, $stored);
    });

    expect($deprecations)
        ->toContain(disallowedClassDeprecation(TestCategory::class, SerializationScope::Block))
        ->and($loaded[0]['image']->getData()->getMarker()[0]['data'][0]['value'])
        ->toBeInstanceOf(TestCategory::class);
});

it('loads a plain block marker array with its element and every other key', function () {
    $category = TestCategoryFactory::createOne();
    $guide = TestGuideFactory::createOne();
    $item = [
        'name' => null,
        'type' => 'object',
        'value' => $category->getId(),
        'label' => 'Front wheel',
    ];

    $steps = loadedSteps($guide, storedImageStepWith($item));
    $loaded = $steps[0]['image']->getData()->getMarker()[0]['data'][0];

    expect($loaded['value']->getId())
        ->toBe($category->getId())
        ->and($loaded['name'])
        ->toBeNull()
        ->and($loaded['label'])
        ->toBe('Front wheel');
});

it('shows the path of an element in a block marker item holding its ID in editmode', function () {
    $category = TestCategoryFactory::createOne();
    $guide = TestGuideFactory::createOne();
    $item = new MarkerHotspotItem([
        'name' => 'category',
        'type' => 'object',
        'value' => $category->getId(),
    ]);
    $steps = loadedSteps($guide, storedImageStepWith($item));

    $editmode = $guide
        ->getClass()
        ->getFieldDefinition('steps')
        ->getDataForEditmode($steps, $guide);

    expect($editmode[0]['data']['image']['marker'][0]['data'][0]->getValue())->toBe($category->getRealFullPath());
});

it('rewrites the ID of an element in a block marker item holding its ID', function () {
    $category = TestCategoryFactory::createOne();
    $copy = TestCategoryFactory::createOne();
    $guide = TestGuideFactory::createOne();
    $item = new MarkerHotspotItem([
        'name' => 'category',
        'type' => 'object',
        'value' => $category->getId(),
    ]);
    $steps = loadedSteps($guide, storedImageStepWith($item));

    $rewritten = $guide
        ->getClass()
        ->getFieldDefinition('steps')
        ->getFieldDefinition('image')
        ->rewriteIds(
            $guide,
            ['object' => [$category->getId() => $copy->getId()]],
            ['injectedData' => $steps[0]['image']->getData()],
        );

    expect($rewritten->getMarker()[0]['data'][0]->getValue())->toBe($copy->getId());
});

it('stores the element of a plain block marker array by ID', function (Closure $createItem, string $kept) {
    $category = TestCategoryFactory::createOne();
    $guide = TestGuideFactory::createOne();
    $image = new Hotspotimage(
        AssetImageFactory::createOne(),
        [],
        [markerWith($createItem($category))],
    );
    $steps = [['image' => new BlockElement('image', 'hotspotimage', $image)]];

    $stored = $guide
        ->getClass()
        ->getFieldDefinition('steps')
        ->getDataForResource($steps, $guide, [
            'owner' => $guide,
            'fieldname' => 'steps',
        ]);

    expect($stored)
        ->toContain(sprintf('s:5:"value";i:%d;', $category->getId()))
        ->toContain($kept);
})->with([
    'a name and a type' => [
        fn (TestCategory $category): array => itemHolding($category),
        's:4:"name";s:7:"element";',
    ],
    'an additional key' => [
        fn (TestCategory $category): array => [...itemHolding($category), 'label' => 'Front wheel'],
        's:5:"label";s:11:"Front wheel";',
    ],
    'no name' => [
        fn (TestCategory $category): array => [...itemHolding($category), 'name' => null],
        's:4:"name";N;',
    ],
]);

it('stores a plain block marker array without an element as it is', function () {
    $guide = TestGuideFactory::createOne();
    $item = [
        'name' => null,
        'type' => 'object',
        'value' => 5,
    ];
    $image = new Hotspotimage(
        AssetImageFactory::createOne(),
        [],
        [markerWith($item)],
    );
    $steps = [['image' => new BlockElement('image', 'hotspotimage', $image)]];

    $stored = $guide
        ->getClass()
        ->getFieldDefinition('steps')
        ->getDataForResource($steps, $guide, [
            'owner' => $guide,
            'fieldname' => 'steps',
        ]);

    expect($stored)
        ->toContain('s:5:"value";i:5;')
        ->not->toContain(MarkerHotspotItem::class);
});

it('reads the markers of an image saved in the admin', function () {
    $definition = (new HotspotimageDefinition())->setName('image');
    $stored = [
        'image__image' => AssetImageFactory::createOne()->getId(),
        'image__hotspots' => file_get_contents(__DIR__ . '/../../Fixtures/hotspots/markers.txt'),
    ];

    $marker = $definition->getDataFromResource($stored)->getMarker();

    expect($marker[0]['data'][0])
        ->toBeInstanceOf(MarkerHotspotItem::class)
        ->and($marker[1]['data'][0]->getValue())
        ->toBe(743);
});
