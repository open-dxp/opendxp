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

use OpenDxp\Model\DataObject\ClassDefinition\Data;
use OpenDxp\Model\DataObject\Data\ElementMetadata;
use OpenDxp\Model\DataObject\Data\ExternalImage;
use OpenDxp\Model\DataObject\Data\ObjectMetadata;
use OpenDxp\Model\DataObject\Data\QuantityValueRange;
use OpenDxp\Model\DataObject\Data\StructuredTable;
use OpenDxp\Model\DataObject\Data\UrlSlug;
use OpenDxp\Test\Factory\QuantityValueUnitFactory;
use OpenDxp\Test\Factory\TestArticleFactory;

it('escapes markup in version previews', function (
    Data $field,
    ExternalImage|QuantityValueRange|StructuredTable|array|bool|string $value,
) {
    $preview = $field->getVersionPreview($value);

    expect($preview)
        ->toContain('&quot;&gt;&lt;b&gt;bold&lt;/b&gt;')
        ->not->toContain('<b>');
})->with([
    'an external image' => [
        fn () => new Data\ExternalImage(),
        fn (): ExternalImage => new ExternalImage('https://example.com/"><b>bold</b>'),
    ],
    'a cell of a structured table' => [
        fn () => (new Data\StructuredTable())
            ->setCols([
                [
                    'key' => 'price',
                    'label' => 'Price',
                    'type' => 'text',
                ],
            ])
            ->setRows([
                [
                    'key' => 'bike',
                    'label' => 'Bike',
                ],
            ]),
        fn (): StructuredTable => new StructuredTable(['bike' => ['price' => '"><b>bold</b>']]),
    ],
    'the labels of a structured table' => [
        fn () => (new Data\StructuredTable())
            ->setCols([
                [
                    'key' => 'price',
                    'label' => '"><b>bold</b>',
                    'type' => 'text',
                ],
            ])
            ->setRows([
                [
                    'key' => 'bike',
                    'label' => '"><b>bold</b>',
                ],
            ]),
        fn (): StructuredTable => new StructuredTable(['bike' => ['price' => '10']]),
    ],
    'the yes label of a boolean select' => [
        fn () => (new Data\BooleanSelect())->setYesLabel('"><b>bold</b>'),
        fn (): bool => true,
    ],
    'the no label of a boolean select' => [
        fn () => (new Data\BooleanSelect())->setNoLabel('"><b>bold</b>'),
        fn (): bool => false,
    ],
    'a URL slug' => [
        fn () => new Data\UrlSlug(),
        fn (): array => [new UrlSlug('/"><b>bold</b>')],
    ],
    'metadata of an object relation' => [
        fn () => new Data\AdvancedManyToManyObjectRelation(),
        function (): array {
            $metadata = new ObjectMetadata(
                'articles',
                ['note'],
                TestArticleFactory::createOne(),
            );
            $metadata->setNote('"><b>bold</b>');

            return [$metadata];
        },
    ],
    'metadata of an element relation' => [
        fn () => new Data\AdvancedManyToManyRelation(),
        function (): array {
            $metadata = new ElementMetadata(
                'elements',
                ['note'],
                TestArticleFactory::createOne(),
            );
            $metadata->setNote('"><b>bold</b>');

            return [$metadata];
        },
    ],
    'a calculated value' => [
        fn () => new Data\CalculatedValue(),
        fn (): string => '"><b>bold</b>',
    ],
    'the unit of a quantity range' => [
        fn () => new Data\QuantityValueRange(),
        fn (): QuantityValueRange => new QuantityValueRange(
            1,
            2,
            QuantityValueUnitFactory::createOne(['abbreviation' => '"><b>bold</b>']),
        ),
    ],
]);

it('keeps the markup of a calculated HTML value in version previews', function () {
    $field = new Data\CalculatedValue();
    $field->setElementType('html');

    $preview = $field->getVersionPreview('<b>bold</b>');

    expect($preview)->toBe('<b>bold</b>');
});

it('links the URL in the version preview of an external image', function () {
    $field = new Data\ExternalImage();

    $preview = $field->getVersionPreview(new ExternalImage('https://example.com/?a=1&b=2'));

    expect($preview)->toEndWith(
        '<br><a href="https://example.com/?a=1&amp;b=2">https://example.com/?a=1&amp;b=2</a>',
    );
});

it('links no script URL in the version preview of an external image', function () {
    $field = new Data\ExternalImage();

    $preview = $field->getVersionPreview(new ExternalImage('javascript:alert(1)'));

    expect($preview)
        ->toEndWith('<br>javascript:alert(1)')
        ->not->toContain('<a');
});

it('escapes markup of a textarea in the object merger', function () {
    $field = new Data\Textarea();

    $preview = $field->getDiffVersionPreview("<b>bold</b>\nnext line");

    expect($preview['html'])->toBe('&lt;b&gt;bold&lt;/b&gt;<br>next line');
});

it('removes event handlers of a WYSIWYG text in the object merger', function () {
    $field = new Data\Wysiwyg();

    $preview = $field->getDiffVersionPreview('<p onclick="alert(1)">text</p>');

    expect($preview['html'])->toBe('<p>text</p>');
});

it('escapes the options of a multiselect in the object merger', function () {
    $field = new Data\Multiselect();
    $field->setOptions([
        [
            'key' => '<b>bold</b>',
            'value' => 'bold',
        ],
    ]);

    $preview = $field->getDiffVersionPreview(['bold']);

    expect($preview['html'])->toBe('<ul><li>&lt;b&gt;bold&lt;/b&gt;</li></ul>');
});

it('passes an escaped preview to the object merger as HTML', function (
    Data $field,
    QuantityValueRange|array|string $value,
    string $html,
) {
    $field->setName('field');

    $diffData = $field->getDiffDataForEditMode($value, TestArticleFactory::createOne());

    expect($diffData[0]['value'])->toBe([
        'html' => $html,
        'type' => 'html',
    ]);
})->with([
    'a calculated value' => [
        fn () => new Data\CalculatedValue(),
        fn (): string => 'Black & White',
        'Black &amp; White',
    ],
    'a URL slug' => [
        fn () => new Data\UrlSlug(),
        fn (): array => [new UrlSlug('/black&white')],
        '/black&amp;white',
    ],
    'a quantity range' => [
        fn () => new Data\QuantityValueRange(),
        fn (): QuantityValueRange => new QuantityValueRange(
            1,
            2,
            QuantityValueUnitFactory::createOne(['abbreviation' => 'B&W']),
        ),
        '[1, 2] B&amp;W',
    ],
]);

it('escapes the field titles of a block in the object merger', function () {
    $input = new Data\Input();
    $input->setName('text');
    $input->setTitle('<b>bold</b>');
    $field = new Data\Block();
    $field->setChildren([$input]);

    $preview = $field->getDiffVersionPreview([['text' => null]]);

    expect($preview['html'])->toContain('<td>&lt;b&gt;bold&lt;/b&gt;</td>');
});
