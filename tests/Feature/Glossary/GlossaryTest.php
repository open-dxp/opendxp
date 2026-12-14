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

namespace OpenDxp\Tests\Feature\Glossary;

use OpenDxp\Bundle\GlossaryBundle\Tool\Processor;
use OpenDxp\Test\Factory\GlossaryFactory;
use OpenDxp\TestFoundation\Container;
use Symfony\Component\DomCrawler\Crawler;

beforeEach(fn () => $this->processor = Container::get(Processor::class));

it('links a glossary term in the text', function (string $term, string $link, string $source, string $expected) {
    GlossaryFactory::createOne([
        'text' => $term,
        'link' => $link,
    ]);

    $parsed = $this->processor->parse($source, [], 'en', document: null, uri: null);

    // Depending on the libxml version, the processor keeps an entity or decodes it. Both sides are compared decoded.
    expect(html_entity_decode($parsed))->toBe(html_entity_decode($expected));
})->with([
    'a term in a sentence' => [
        'Glossary',
        '/test',
        '<head></head><body><p>A test of the Glossary</p></body>',
        '<head></head><body><p>A test of the <a class="opendxp_glossary" href="/test">Glossary</a></p></body>',
    ],
    'a term behind a non breaking space' => [
        'Entity',
        '/test',
        '<head></head><body><p>A test of&nbsp;Entity &copy;</p></body>',
        '<head></head><body><p>A test of&nbsp;<a class="opendxp_glossary" href="/test">Entity</a> &copy;</p></body>',
    ],
    'a term between a non breaking space and a copyright sign' => [
        'Eintrag',
        '/test',
        '<head></head><body><p>Test &nbsp; Eintrag ©</p></body>',
        '<head></head><body><p>Test &nbsp; <a class="opendxp_glossary" href="/test">Eintrag</a> &copy;</p></body>',
    ],
    'a term next to an ampersand' => [
        'hans',
        '/hans',
        '<p>hans &amp; gretl</p>',
        '<p><a class="opendxp_glossary" href="/hans">hans</a> &amp; gretl</p>',
    ],
    'a term in another case next to an angle bracket' => [
        'huber',
        '/huber',
        '<p>Huber &lt;&gt; is the best</p>',
        '<p><a class="opendxp_glossary" href="/huber">Huber</a> &lt;&gt; is the best</p>',
    ],
    'a term next to an attribute with a closing body tag' => [
        'Widget',
        '/widget',
        '<p>Widget <span title="&lt;/body&gt;">x</span></p>',
        '<p><a class="opendxp_glossary" href="/widget">Widget</a> <span title="&lt;/body&gt;">x</span></p>',
    ],
    'a term deep inside markup' => [
        'HTML',
        '/test',
        <<<'HTML'
            <section class="c-content">
                <div class="container">
                    <h2 class="text-center">Seit&nbsp; 1909</h2>
                    <p>Another &nbsp; HTML &copy;</p>
                </div>
            </section>
            HTML,
        <<<'HTML'
            <section class="c-content">
                <div class="container">
                    <h2 class="text-center">Seit&nbsp; 1909</h2>
                    <p>Another &nbsp; <a class="opendxp_glossary" href="/test">HTML</a> &copy;</p>
                </div>
            </section>
            HTML,
    ],
]);

it('links a term only as often as the limit allows', function () {
    GlossaryFactory::createOne([
        'text' => 'Widget',
        'link' => '/widget',
    ]);

    $parsed = new Crawler($this->processor->parse(
        '<p>A Widget</p><p>Another Widget and a Widget</p>',
        ['limit' => 2],
        'en',
        document: null,
        uri: null,
    ));

    expect($parsed->filter('a.opendxp_glossary')->count())->toBe(2);
});

it('keeps link and abbreviation inside their attributes', function () {
    GlossaryFactory::createOne([
        'text' => '"Widget"',
        'link' => 'https://example.com/?q=$0" data-link="1',
        'abbr' => 'A \\0" data-abbr="1',
    ]);

    $parsed = new Crawler($this->processor->parse('<p>Our "Widget" tool</p>', [], 'en', document: null, uri: null));

    expect($parsed->filter('[data-link], [data-abbr]')->count())
        ->toBe(0)
        ->and($parsed->filter('a.opendxp_glossary > abbr.opendxp_glossary')->count())
        ->toBe(1)
        ->and($parsed->filter('abbr.opendxp_glossary')->attr('title'))
        ->toBe('A \\0" data-abbr="1');
});

it('renders only the abbreviation for a url that runs a script', function () {
    GlossaryFactory::createOne([
        'text' => 'Widget',
        'link' => 'javascript:alert(1)',
        'abbr' => 'A small thing',
    ]);

    $parsed = new Crawler($this->processor->parse('<p>A Widget</p>', [], 'en', document: null, uri: null));

    expect($parsed->filter('a')->count())
        ->toBe(0)
        ->and($parsed->filter('abbr.opendxp_glossary')->attr('title'))
        ->toBe('A small thing');
});

it('renders no link for a url that runs a script', function (string $link) {
    GlossaryFactory::createOne([
        'text' => 'Widget',
        'link' => $link,
    ]);

    $parsed = new Crawler($this->processor->parse('<p>A Widget</p>', [], 'en', document: null, uri: null));

    expect($parsed->filter('a')->count())
        ->toBe(0)
        ->and($parsed->filter('p')->text())
        ->toBe('A Widget');
})->with('script urls');

it('links a shorter term only outside a longer term', function () {
    GlossaryFactory::createOne([
        'text' => 'Donec vitae',
        'link' => '/donec-vitae',
    ]);
    GlossaryFactory::createOne([
        'text' => 'Donec',
        'link' => '/donec',
    ]);

    $parsed = new Crawler($this->processor->parse('<p>Donec vitae and Donec</p>', [], 'en', document: null, uri: null));

    expect($parsed->filter('a[href="/donec-vitae"]')->text())
        ->toBe('Donec vitae')
        ->and($parsed->filter('a[href="/donec"]')->text())
        ->toBe('Donec')
        ->and($parsed->filter('a a')->count())
        ->toBe(0);
});

it('links an exact term only as a whole word next to non-ASCII letters', function () {
    GlossaryFactory::createOne([
        'text' => 'ball',
        'link' => '/ball',
        'exactmatch' => true,
    ]);

    $parsed = new Crawler($this->processor->parse('<p>A Fußball is a ball</p>', [], 'en', document: null, uri: null));

    expect($parsed->filter('a.opendxp_glossary')->count())->toBe(1);
});

it('links an exact term only as a whole word next to a linked term', function () {
    GlossaryFactory::createOne([
        'text' => 'Widget',
        'link' => '/widget',
    ]);
    GlossaryFactory::createOne([
        'text' => 'ball',
        'link' => '/ball',
        'exactmatch' => true,
    ]);

    $parsed = new Crawler($this->processor->parse('<p>Widgetball or ball</p>', [], 'en', document: null, uri: null));

    expect($parsed->filter('a[href="/ball"]')->count())->toBe(1);
});

it('links no term on the page it links to', function () {
    GlossaryFactory::createOne([
        'text' => 'Widget',
        'link' => '/widget/',
    ]);

    $parsed = new Crawler($this->processor->parse('<p>A Widget</p>', [], 'en', document: null, uri: '/widget'));

    expect($parsed->filter('a')->count())->toBe(0);
});

it('keeps escaped markup escaped', function (string $source) {
    GlossaryFactory::createOne([
        'text' => 'Widget',
        'link' => '/widget',
    ]);

    $parsed = new Crawler($this->processor->parse($source, [], 'en', document: null, uri: null));

    expect($parsed->filter('b#marker')->count())
        ->toBe(0)
        ->and($parsed->filter('a[href="/widget"]')->count())
        ->toBe(1);
})->with([
    'in another element' => '<div><p>A Widget</p><p>&lt;b id="marker"&gt;text&lt;/b&gt;</p></div>',
    'in the same element' => '<p>A Widget and &lt;b id="marker"&gt;text&lt;/b&gt;</p>',
    'in an attribute of a child element' => '<p>A Widget <span title="Widget&lt;b id=marker&gt;">x</span></p>',
]);

it('leaves a term inside a blocked element unlinked', function (string $source) {
    GlossaryFactory::createOne([
        'text' => 'Widget',
        'link' => '/widget',
    ]);

    $parsed = new Crawler($this->processor->parse($source, [], 'en', document: null, uri: null));

    expect($parsed->filter('a.opendxp_glossary')->count())->toBe(0);
})->with([
    'in a link' => '<p><a href="/other"><span>Widget</span></a></p>',
    'in a heading' => '<h2><span>Widget</span></h2>',
    'in a noscript element' => '<noscript><p>Widget</p></noscript>',
]);
