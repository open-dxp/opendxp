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

namespace OpenDxp\Tests\Feature\Document;

use OpenDxp\Model\Document\Editable;
use OpenDxp\Navigation\Builder;
use OpenDxp\Test\Factory\DocumentLinkFactory;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\TestFoundation\Container;

it('renders the stored value of an editable as text', function (Editable $editable, string $html) {
    expect($editable->frontend())->toBe($html);
})->with([
    'select' => [
        fn () => (new Editable\Select())->setDataFromEditmode('<b>A & B</b>'),
        '&lt;b&gt;A &amp; B&lt;/b&gt;',
    ],
    'select without a value' => [fn () => new Editable\Select(), ''],
    'number' => [fn () => (new Editable\Numeric())->setDataFromEditmode('<b>1</b>'), '&lt;b&gt;1&lt;/b&gt;'],
    'multiselect' => [
        fn () => (new Editable\Multiselect())->setDataFromEditmode(['<b>A</b>', 'B']),
        '&lt;b&gt;A&lt;/b&gt;,B',
    ],
    'table' => [
        fn () => (new Editable\Table())->setDataFromEditmode([['<b>A</b>']]),
        '<table border="0" cellpadding="0" cellspacing="0"><tr><td>&lt;b&gt;A&lt;/b&gt;</td></tr></table>',
    ],
]);

it('renders the options of a table', function (array $config, array $editmodeData, string $html) {
    $table = (new Editable\Table())->setDataFromEditmode($editmodeData);
    $table->setConfig($config);

    expect($table->frontend())->toBe($html);
})->with([
    'leading header rows in the head' => [
        ['rowOptions' => true],
        ['data' => [['H1'], ['H2'], ['A']], 'rowOptions' => [['header' => true], ['header' => true]]],
        '<table border="0" cellpadding="0" cellspacing="0"><thead><tr><th scope="col">H1</th></tr><tr><th scope="col">H2</th></tr></thead>'
        . '<tbody><tr><td>A</td></tr></tbody></table>',
    ],
    'a header row between other rows' => [
        ['rowOptions' => true],
        ['data' => [['A'], ['H']], 'rowOptions' => [1 => ['header' => true]]],
        '<table border="0" cellpadding="0" cellspacing="0"><tr><td>A</td></tr><tr><th scope="col">H</th></tr></table>',
    ],
    'header rows turned off' => [
        ['rowOptions' => false],
        ['data' => [['H']], 'rowOptions' => [['header' => true]]],
        '<table border="0" cellpadding="0" cellspacing="0"><tr><td>H</td></tr></table>',
    ],
    'caption and classes' => [
        [
            'tableOptions' => ['caption' => true, 'striped' => ['class' => 'table-striped']],
            'rowOptions' => ['highlighted' => ['class' => 'is-<b>']],
        ],
        [
            'data' => [['<b>Key</b>', 'Value']],
            'tableOptions' => ['caption' => '<b>Caption</b>', 'striped' => true],
            'rowOptions' => [['highlighted' => true]],
        ],
        '<table border="0" cellpadding="0" cellspacing="0" class="table-striped"><caption>&lt;b&gt;Caption&lt;/b&gt;</caption>'
        . '<tr class="is-&lt;b&gt;"><td>&lt;b&gt;Key&lt;/b&gt;</td><td>Value</td></tr></table>',
    ],
    'header column and column classes' => [
        ['rowOptions' => true, 'columnOptions' => ['header' => true, 'numeric' => ['class' => 'is-numeric']]],
        [
            'data' => [['Size', 'Price'], ['S', '19.90']],
            'rowOptions' => [['header' => true]],
            'columnOptions' => [['header' => true], ['numeric' => true]],
        ],
        '<table border="0" cellpadding="0" cellspacing="0"><thead><tr><th scope="col">Size</th><th scope="col" class="is-numeric">Price</th></tr></thead>'
        . '<tbody><tr><th scope="row">S</th><td class="is-numeric">19.90</td></tr></tbody></table>',
    ],
    'column options without config' => [
        [],
        ['data' => [['A']], 'columnOptions' => [['header' => true]]],
        '<table border="0" cellpadding="0" cellspacing="0"><tr><td>A</td></tr></table>',
    ],
    'options without config' => [
        [],
        ['data' => [['A']], 'tableOptions' => ['caption' => 'Caption'], 'rowOptions' => [['header' => true]]],
        '<table border="0" cellpadding="0" cellspacing="0"><tr><td>A</td></tr></table>',
    ],
]);

it('offers no table options unless they are configured', function (array $config) {
    $definition = (new Editable\Table())->setConfig($config)->getEditmodeDefinition();

    expect($definition['config'])->toMatchArray(['tableOptions' => [], 'rowOptions' => [], 'columnOptions' => []]);
})->with([
    'not set' => [[]],
    'turned off' => [['tableOptions' => false, 'rowOptions' => false, 'columnOptions' => false]],
    'empty' => [['tableOptions' => [], 'rowOptions' => [], 'columnOptions' => []]],
]);

it('offers the built-in table options when they are turned on', function () {
    $definition = (new Editable\Table())
        ->setConfig(['tableOptions' => true, 'rowOptions' => true, 'columnOptions' => true])
        ->getEditmodeDefinition();

    expect($definition['config'])->toMatchArray([
        'tableOptions' => ['caption' => ['type' => 'input', 'label' => 'table_caption']],
        'rowOptions' => ['header' => ['type' => 'checkbox', 'label' => 'table_header_row']],
        'columnOptions' => ['header' => ['type' => 'checkbox', 'label' => 'table_column_header']],
    ]);
});

it('offers the built-in header column when column options name it', function () {
    $definition = (new Editable\Table())->setConfig(['columnOptions' => ['header' => true]])->getEditmodeDefinition();

    expect($definition['config']['columnOptions'])->toBe(['header' => ['type' => 'checkbox', 'label' => 'table_column_header']]);
});

it('renders the stored value as it is when escaping is turned off', function (Editable $editable) {
    $editable->setConfig(['htmlspecialchars' => false]);

    expect($editable->frontend())->toBe('<b>A</b>');
})->with([
    'select' => [fn () => (new Editable\Select())->setDataFromEditmode('<b>A</b>')],
    'number' => [fn () => (new Editable\Numeric())->setDataFromEditmode('<b>A</b>')],
    'multiselect' => [fn () => (new Editable\Multiselect())->setDataFromEditmode(['<b>A</b>'])],
]);

it('renders no video for an ID that is no plain word', function (string $type) {
    $video = (new Editable\Video())->setDataFromEditmode([
        'type' => $type,
        'path' => '"><img src=x onerror=alert(1)>',
        'poster' => '',
    ]);

    expect($video->frontend())->not->toContain('<iframe')->not->toContain('<img src=x');
})->with(['youtube', 'dailymotion']);

it('embeds a Dailymotion video from a URL with a query', function () {
    $video = (new Editable\Video())->setDataFromEditmode([
        'type' => 'dailymotion',
        'path' => 'https://www.dailymotion.com/video/x8abc12?playlist=x6hynp',
        'poster' => '',
    ]);

    expect($video->frontend())->toContain('src="https://www.dailymotion.com/embed/video/x8abc12?');
});

it('removes event handlers from wysiwyg text that comes from the editor', function () {
    $wysiwyg = (new Editable\Wysiwyg())->setDataFromEditmode('<p onclick="alert(1)">text</p>');

    expect($wysiwyg->getData())->toBe('<p>text</p>');
});

it('drops a script URL from a link document', function () {
    $link = DocumentLinkFactory::createOne([
        'linktype' => 'direct',
        'direct' => 'javascript:alert(1)',
    ]);

    expect($link->getHref())->toBe('');
});

it('escapes the target and the navigation properties in the html of a link document', function () {
    $link = DocumentLinkFactory::createOne([
        'linktype' => 'direct',
        'direct' => 'https://example.com/"',
    ]);

    $link->setProperty('navigation_parameters', 'text', 'a=1');
    $link->setProperty('navigation_title', 'text', '"><b>');

    expect($link->getHtml())
        ->toContain('href="https://example.com/&quot;?a=1"')
        ->toContain('title="&quot;&gt;&lt;b&gt;"');
});

it('links a navigation page to no script URL', function () {
    $root = DocumentPageFactory::createOne();
    $link = DocumentLinkFactory::new()->withParent($root)->create([
        'linktype' => 'direct',
        'direct' => '',
    ]);
    $link->setProperty('navigation_parameters', 'text', 'javascript:alert(1)');
    $link->save();

    $navigation = Container::get(Builder::class)->getNavigation(['root' => $root, 'cache' => false]);

    expect(array_values($navigation->getPages())[0]->getHref())->toBe('');
});
