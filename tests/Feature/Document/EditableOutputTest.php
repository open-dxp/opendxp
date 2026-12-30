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

it('does render an empty string in textareas if the value is null', function () {
    $textarea = (new Editable\Textarea())->setDataFromResource(null);
    expect($textarea->frontend())->toBe('');
});

it('does render `0` in textareas', function () {
    $textarea = (new Editable\Textarea())->setDataFromEditmode('0');
    expect($textarea->frontend())->toBe('0');
});
