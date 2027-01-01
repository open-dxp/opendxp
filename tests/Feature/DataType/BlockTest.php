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

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Carbon\CarbonPeriodImmutable;
use Exception;
use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Model\Asset;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\Data\BlockElement;
use OpenDxp\Model\DataObject\Data\Consent;
use OpenDxp\Model\DataObject\Data\ElementMetadata;
use OpenDxp\Model\DataObject\Data\ExternalImage;
use OpenDxp\Model\DataObject\Data\Hotspotimage;
use OpenDxp\Model\DataObject\Data\Link;
use OpenDxp\Model\DataObject\Data\StructuredTable;
use OpenDxp\Model\DataObject\TestGuide;
use OpenDxp\Model\Document;
use OpenDxp\Model\Element\Data\MarkerHotspotItem;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\TestCategoryFactory;
use OpenDxp\Test\Factory\TestGuideFactory;
use OpenDxp\Test\Serialization\UntrustedObject;
use OpenDxp\Test\Settings;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;
use OpenDxp\Tool\ClassNotAllowedException;

afterEach(fn () => UntrustedObject::clear());

/**
 * A second request reads the object from the cache before it saves it again.
 */
function savedAgainFromTheCache(TestGuide $object): TestGuide
{
    cachedCopyOf($object)->save();

    return Elements::refresh($object);
}

/**
 * @return array<string, BlockElement>
 */
function blockReferencing(Document $page, Asset $image, string $textField, string $linkField, string $imageField): array
{
    $link = new Link();
    $link->setPath($page->getFullPath());

    $hotspots = [
        [
            'name' => 'hotspot1',
            'width' => 10,
            'height' => 20,
            'top' => 30,
            'left' => 40,
        ],
        [
            'name' => 'hotspot2',
            'width' => 10,
            'height' => 50,
            'top' => 20,
            'left' => 40,
        ],
    ];

    return [
        $textField => new BlockElement($textField, 'input', 'test-input'),
        $linkField => new BlockElement($linkField, 'input', $link),
        $imageField => new BlockElement(
            $imageField,
            'hotspotimage',
            new Hotspotimage($image, $hotspots),
        ),
    ];
}

/**
 * Returns the stored form of a block with one step. Its title holds the given value.
 */
function storedStepWith(object $value): string
{
    $title = [
        'name' => 'title',
        'type' => 'input',
        'data' => $value,
    ];

    return serialize([['title' => $title]]);
}

/**
 * Reads the guide out of the cache. The other guides are cached as well.
 *
 * The class definition stays in the runtime cache, so its block tips is still lazy.
 */
function cachedCopyWithLazyTips(TestGuide $guide, TestGuide ...$otherGuides): TestGuide
{
    $classId = $guide->getClassId();
    useApplicationCache();
    ClassDefinition::getById($classId)
        ->getFieldDefinition('localizedfields')
        ->getFieldDefinition('tips')
        ->setLazyLoading(true);
    foreach ([$guide, ...$otherGuides] as $cachedGuide) {
        cacheAsAnEarlierRequest($cachedGuide);
    }
    RuntimeCache::clear([sprintf('class_%s', $classId)]);

    return TestGuide::getById($guide->getId());
}

it('keeps the references of a block through a save from the cache', function () {
    $page = DocumentPageFactory::createOne();
    $image = AssetImageFactory::createOne();
    $object = TestGuideFactory::createOne([
        'steps' => [blockReferencing($page, $image, 'title', 'link', 'image')],
    ]);

    $block = savedAgainFromTheCache($object)->getSteps()[0];

    expect($block['link']->getData()->getElement())
        ->getId()
        ->toBe($page->getId())
        ->and($block['image']->getData()->getImage())
        ->getId()
        ->toBe($image->getId());
});

it('keeps the references of a localized block through a save from the cache', function () {
    $page = DocumentPageFactory::createOne();
    $image = AssetImageFactory::createOne();
    $object = TestGuideFactory::new()
        ->withLocalizedValues(
            'tips',
            ['de' => [blockReferencing($page, $image, 'tipText', 'tipLink', 'tipImage')]],
        )
        ->create();

    $block = savedAgainFromTheCache($object)->getTips('de')[0];

    expect($block['tipLink']->getData()->getElement())
        ->getId()
        ->toBe($page->getId())
        ->and($block['tipImage']->getData()->getImage())
        ->getId()
        ->toBe($image->getId());
});

it('reads a lazy localized block from the cache', function () {
    $guide = TestGuideFactory::new()
        ->withLocalizedValues('tips', ['de' => [['tipText' => new BlockElement('tipText', 'input', 'Tipp')]]])
        ->create();

    $cached = cachedCopyWithLazyTips($guide);

    // A language without the block comes first, because reading a block marks it as loaded in every language.
    expect($cached->getTips('en'))
        ->toBe([])
        ->and($cached->getTips('de')[0]['tipText']->getData())
        ->toBe('Tipp');
});

it('inherits a lazy localized block from the cache', function () {
    $parent = TestGuideFactory::new()
        ->withLocalizedValues('tips', ['de' => [['tipText' => new BlockElement('tipText', 'input', 'Tipp')]]])
        ->create();
    $child = TestGuideFactory::new()
        ->withParent($parent)
        ->create();

    // The parent takes over the context of the child, so it has to come from the cache too.
    $cached = cachedCopyWithLazyTips($child, $parent);

    expect($cached->getTips('de')[0]['tipText']->getData())->toBe('Tipp');
});

it('reads the current relation of a block through another object', function () {
    $first = TestCategoryFactory::createOne();
    $second = TestCategoryFactory::createOne();
    $relation = new BlockElement(
        'tipTools',
        'advancedManyToManyRelation',
        [new ElementMetadata('tipTools', [], $first)],
    );
    $source = TestGuideFactory::new()
        ->withLocalizedValues(
            'tips',
            ['de' => [['tipTools' => $relation]]],
        )
        ->create();
    $pointing = TestFieldTypesFactory::createOne(['href' => $source]);

    $source
        ->getTips('de')[0]['tipTools']
        ->setData([new ElementMetadata('tipTools', [], $second)]);
    $source->save();
    $current = Elements::refresh($pointing)->getHref()->getTips('de')[0]['tipTools']->getData();

    expect($current[0]->getElement())->getId()->toBe($second->getId());
});

it('rejects a block item with an original index outside the saved block', function () {
    $object = TestGuideFactory::new()
        ->withSections('first', 'second')
        ->create();
    $submitted = [
        [
            'oIndex' => 2,
            'data' => ['localizedfields' => ['de' => ['heading' => 'third']]],
        ],
    ];
    $block = $object->getClass()->getFieldDefinition('sections');

    expect(fn () => $block->getDataFromEditmode($submitted, $object))
        ->toThrow(Exception::class, 'item with orginal index 2 not found');
});

it('keeps a date range of a block a carbon period after the cache', function () {
    $element = new BlockElement('period', 'dateRange', CarbonPeriod::create(Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31')));

    expect(unserialize(serialize($element))->getData())->toBeInstanceOf(CarbonPeriod::class);
});

it('loads the objects of core field types in a block without a deprecation', function () {
    $item = new MarkerHotspotItem([
        'name' => 'note',
        'type' => 'textarea',
        'value' => 'text',
    ]);
    $image = new Hotspotimage(
        AssetImageFactory::createOne(),
        [],
        [markerWith($item)],
    );
    $start = Carbon::parse('2026-01-01');
    $end = Carbon::parse('2026-01-31');
    $consent = new Consent(true);
    $externalImage = new ExternalImage('https://example.com/image.jpg');
    $table = new StructuredTable(['row1' => ['col1' => 1]]);
    $object = TestFieldTypesFactory::createOne([
        'block' => [
            [
                'blockConsent' => new BlockElement('blockConsent', 'consent', $consent),
                'blockDate' => new BlockElement('blockDate', 'date', $start),
                'blockDatetime' => new BlockElement('blockDatetime', 'datetime', $end),
                'blockDateRange' => new BlockElement(
                    'blockDateRange',
                    'dateRange',
                    CarbonPeriod::create($start, $end),
                ),
                'blockExternalImage' => new BlockElement('blockExternalImage', 'externalImage', $externalImage),
                'blockStructuredTable' => new BlockElement('blockStructuredTable', 'structuredTable', $table),
                'blockHotspotimage' => new BlockElement('blockHotspotimage', 'hotspotimage', $image),
            ],
            [
                'blockDateRange' => new BlockElement(
                    'blockDateRange',
                    'dateRange',
                    CarbonPeriodImmutable::create($start, $end),
                ),
            ],
        ],
    ]);
    $block = null;

    $deprecations = deprecationsTriggeredBy(function () use ($object, &$block) {
        $block = Elements::refresh($object)->getBlock()[0];
    });

    expect($deprecations)
        ->toBe([])
        ->and($block['blockConsent']->getData())
        ->toBeInstanceOf(Consent::class)
        ->and($block['blockDate']->getData())
        ->toBeInstanceOf(Carbon::class)
        ->and($block['blockDateRange']->getData())
        ->toBeInstanceOf(CarbonPeriod::class)
        ->and($block['blockExternalImage']->getData())
        ->toBeInstanceOf(ExternalImage::class)
        ->and($block['blockStructuredTable']->getData())
        ->toBeInstanceOf(StructuredTable::class)
        ->and($block['blockHotspotimage']->getData()->getMarker()[0]['data'][0])
        ->toBeInstanceOf(MarkerHotspotItem::class);
});

it('rejects a disallowed class in a block in strict mode', function () {
    $guide = TestGuideFactory::createOne();
    $stored = storedStepWith(new UntrustedObject());

    Settings::override(['serialization' => ['strict' => true]]);

    expect(fn () => loadedSteps($guide, $stored))
        ->toThrow(
            ClassNotAllowedException::class,
            sprintf('Unserializing "%s" in scope "block" is not allowed.', UntrustedObject::class),
        )
        ->and(UntrustedObject::isUnserialized())
        ->toBeFalse();
});

it('loads a date with a locale in a block without a deprecation', function () {
    $guide = TestGuideFactory::createOne();
    $stored = storedStepWith(Carbon::parse('2026-01-01')->locale('de'));
    $loaded = null;

    $deprecations = deprecationsTriggeredBy(function () use ($guide, $stored, &$loaded) {
        $loaded = loadedSteps($guide, $stored);
    });

    expect($deprecations)
        ->toBe([])
        ->and($loaded[0]['title']->getData())
        ->toBeInstanceOf(Carbon::class);
});
