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

namespace OpenDxp\Bundle\GlossaryBundle\Tool;

use DOMDocument;
use DOMElement;
use DOMText;
use DOMXPath;
use OpenDxp\Bundle\GlossaryBundle\Model\Glossary;
use OpenDxp\Cache;
use OpenDxp\Http\Request\Resolver\DocumentResolver;
use OpenDxp\Http\Request\Resolver\EditmodeResolver;
use OpenDxp\Http\RequestHelper;
use OpenDxp\Model\Document;
use OpenDxp\Model\Site;
use OpenDxp\Security\SecurityHelper;
use OpenDxp\Tool\DomCrawler;

/**
 * @internal
 */
class Processor
{
    /**
     * Keeps terms in these elements unlinked, independent of blocked_tags:
     * - A link inside a link is invalid HTML.
     * - A browser reads the content of the other elements as raw text. Inserted markup would break out of the element.
     */
    private const array ALWAYS_BLOCKED_TAGS = [
        'a',
        'iframe',
        'noembed',
        'noframes',
        'noscript',
        'plaintext',
        'script',
        'style',
        'textarea',
        'title',
        'xmp',
    ];

    public function __construct(
        private readonly RequestHelper $requestHelper,
        private readonly EditmodeResolver $editmodeResolver,
        private readonly DocumentResolver $documentResolver,
        private readonly array $blockedTags = []
    ) {
    }

    /**
     * Process glossary entries in content string
     */
    public function process(string $content, array $options): string
    {
        if ($this->editmodeResolver->isEditmode()) {
            return $content;
        }

        $locale = $this->requestHelper->getMainRequest()->getLocale();
        $currentDocument = $this->documentResolver->getDocument();
        $uri = $this->requestHelper->getMainRequest()->getRequestUri();

        return $this->parse($content, $options, $locale, $currentDocument, $uri);
    }

    public function parse(string $content, array $options, string $locale, ?Document $document, ?string $uri): string
    {
        $terms = $this->getTerms($locale);
        if ($terms === []) {
            return $content;
        }

        $limit = (int) ($options['limit'] ?? -1);
        $terms = array_filter(
            $terms,
            fn (GlossaryTerm $term): bool => !$this->isLinkToCurrentPage($term, $document, $uri),
        );
        $replacementCounts = array_fill_keys(array_keys($terms), 0);

        $html = new DomCrawler($content);
        $root = $html->getNode(0);
        $textNodes = (new DOMXPath($root->ownerDocument))->query('.//text()[normalize-space()]', $root);

        foreach ($textNodes as $textNode) {
            if ($textNode instanceof DOMText && !$this->isInBlockedTag($textNode)) {
                $this->replaceTerms($textNode, $terms, $limit, $replacementCounts);
            }
        }

        $result = $html->html();
        $html->clear();

        return $result;
    }

    private function isLinkToCurrentPage(GlossaryTerm $term, ?Document $document, ?string $uri): bool
    {
        if ($term->link === null) {
            return false;
        }

        $link = rtrim($term->link, ' /');

        if ($document instanceof Document) {
            if ($term->documentId === $document->getId() || $link === $document->getFullPath()) {
                return true;
            }
        }

        return $link === $uri;
    }

    private function isInBlockedTag(DOMText $textNode): bool
    {
        for ($node = $textNode->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            $tagName = strtolower($node->nodeName);
            if (in_array($tagName, self::ALWAYS_BLOCKED_TAGS, true) || in_array($tagName, $this->blockedTags, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Expects the terms sorted longest first, as getTerms() loads them. A shorter term never matches inside a
     * replaced longer term.
     *
     * @param array<int, GlossaryTerm> $terms
     * @param array<int, int> $replacementCounts
     */
    private function replaceTerms(DOMText $textNode, array $terms, int $limit, array &$replacementCounts): void
    {
        $text = $textNode->data;
        $elements = [];
        $lengths = [];

        foreach ($terms as $index => $term) {
            preg_match_all($term->pattern, $text, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[0] ?? [] as [$match, $offset]) {
                $length = strlen($match);
                if ($replacementCounts[$index] === $limit || $this->isReplaced($lengths, $offset, $length)) {
                    continue;
                }

                $elements[$offset] = $this->createTermElement($textNode->ownerDocument, $term, $match);
                $lengths[$offset] = $length;
                $replacementCounts[$index]++;
            }
        }

        if ($elements === []) {
            return;
        }

        ksort($elements);
        $position = 0;

        foreach ($elements as $offset => $element) {
            if ($offset > $position) {
                $before = $textNode->ownerDocument->createTextNode(substr($text, $position, $offset - $position));
                $textNode->parentNode->insertBefore($before, $textNode);
            }

            $textNode->parentNode->insertBefore($element, $textNode);
            $position = $offset + $lengths[$offset];
        }

        if ($position < strlen($text)) {
            $after = $textNode->ownerDocument->createTextNode(substr($text, $position));
            $textNode->parentNode->insertBefore($after, $textNode);
        }

        $textNode->parentNode->removeChild($textNode);
    }

    /**
     * @param array<int, int> $lengths
     */
    private function isReplaced(array $lengths, int $offset, int $length): bool
    {
        foreach ($lengths as $replacedOffset => $replacedLength) {
            if ($offset < $replacedOffset + $replacedLength && $replacedOffset < $offset + $length) {
                return true;
            }
        }

        return false;
    }

    private function createTermElement(DOMDocument $document, GlossaryTerm $term, string $text): DOMElement
    {
        $content = $document->createTextNode($text);

        if ($term->abbreviation !== null) {
            $abbreviation = $document->createElement('abbr');
            $abbreviation->setAttribute('class', 'opendxp_glossary');
            $abbreviation->setAttribute('title', $term->abbreviation);
            $abbreviation->appendChild($content);

            if ($term->link === null) {
                return $abbreviation;
            }

            $content = $abbreviation;
        }

        $link = $document->createElement('a');
        $link->setAttribute('class', 'opendxp_glossary');
        $link->setAttribute('href', $term->link);
        $link->appendChild($content);

        return $link;
    }

    /**
     * @return array<int, GlossaryTerm>
     */
    private function getTerms(string $locale): array
    {
        $siteId = '';
        if (Site::isSiteRequest()) {
            $siteId = Site::getCurrentSite()->getId();
        }

        $cacheKey = 'glossary_terms_' . $locale . '_' . $siteId;

        if (Cache\RuntimeCache::isRegistered($cacheKey)) {
            return Cache\RuntimeCache::get($cacheKey);
        }

        $terms = Cache::load($cacheKey);
        if ($terms === false) {
            $list = new Glossary\Listing();
            $list->setCondition("(language = ? OR language IS NULL OR language = '') AND (site = ? OR site IS NULL OR site = '')", [$locale, $siteId]);
            $list->setOrderKey('LENGTH(`text`)', false);
            $list->setOrder('DESC');

            $terms = $this->createTerms($list->getDataArray());
            Cache::save($terms, $cacheKey, ['glossary'], null, 995);
        }

        Cache\RuntimeCache::set($cacheKey, $terms);

        return $terms;
    }

    /**
     * @return array<int, GlossaryTerm>
     */
    private function createTerms(array $data): array
    {
        $terms = [];

        foreach ($data as $row) {
            $link = ($row['link'] && !SecurityHelper::isScriptUrl($row['link'])) ? $row['link'] : null;
            $abbreviation = $row['abbr'] ?: null;

            if (!$row['text'] || ($link === null && $abbreviation === null)) {
                continue;
            }

            $documentId = null;
            if ($link !== null && (int) $link && $linkedDocument = Document::getById((int) $link)) {
                $link = $linkedDocument->getFullPath();
                $documentId = $linkedDocument->getId();
            }

            $pattern = preg_quote($row['text'], '/');
            if ($row['exactmatch']) {
                $pattern = '(?<!\w)' . $pattern . '(?!\w)';
            }

            $terms[] = new GlossaryTerm(
                pattern: '/' . $pattern . '/u' . ($row['casesensitive'] ? '' : 'i'),
                link: $link,
                abbreviation: $abbreviation,
                documentId: $documentId,
            );
        }

        return $terms;
    }
}
