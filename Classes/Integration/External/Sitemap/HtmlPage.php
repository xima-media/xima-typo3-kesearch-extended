<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External\Sitemap;

/**
 * The parts of an HTML page the sitemap adapter indexes.
 *
 * @internal
 */
final readonly class HtmlPage
{
    private const REMOVED_ELEMENTS = ['script', 'style', 'noscript', 'template', 'svg'];

    /**
     * Elements whose text continues the text around them. Every other element
     * separates words, so "<p>a</p><p>b</p>" is "a b" and not "ab".
     */
    private const INLINE_ELEMENTS = ['a', 'abbr', 'b', 'bdi', 'bdo', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'i', 'ins', 'kbd', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var'];

    private function __construct(
        private \DOMDocument $document,
        private \DOMXPath $xPath,
    ) {
    }

    /**
     * @param string $html UTF-8
     */
    public static function fromHtml(string $html): self
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);

        return new self($document, new \DOMXPath($document));
    }

    public function title(): string
    {
        return self::normalizeWhitespace((string)$this->xPath->evaluate('string(//title)'));
    }

    public function description(): string
    {
        return self::normalizeWhitespace($this->metaContent('description'));
    }

    public function isNoindex(): bool
    {
        foreach ($this->elements('//meta[@name][@content]') as $meta) {
            if (strtolower(trim($meta->getAttribute('name'))) === 'robots' && self::forbidsIndexing($meta->getAttribute('content'))) {
                return true;
            }
        }

        return false;
    }

    public static function forbidsIndexing(string $robotsDirectives): bool
    {
        return preg_match('/\b(noindex|none)\b/i', $robotsDirectives) === 1;
    }

    /**
     * The URL relative URLs of the page are resolved against, if it is not
     * the URL of the page.
     */
    public function baseUrl(): ?string
    {
        $base = $this->elements('//base[@href]')[0] ?? null;

        return $base !== null ? trim($base->getAttribute('href')) : null;
    }

    public function canonicalUrl(): ?string
    {
        foreach ($this->elements('//link[@rel][@href]') as $link) {
            if (in_array('canonical', preg_split('/\s+/', strtolower($link->getAttribute('rel'))) ?: [], true)) {
                return trim($link->getAttribute('href'));
            }
        }

        return null;
    }

    public function language(): ?string
    {
        $language = trim((string)$this->document->documentElement?->getAttribute('lang'));

        return preg_match('/^[a-z]{2,3}(?:[-_][a-z0-9]{1,8})*$/i', $language) === 1 ? $language : null;
    }

    /**
     * The text of the elements matching $contentXPath without the elements
     * matching $excludeXPath, null if no element matches $contentXPath.
     */
    public function content(string $contentXPath, ?string $excludeXPath): ?string
    {
        $removedXPath = '//' . implode(' | //', self::REMOVED_ELEMENTS) . ($excludeXPath !== null ? ' | ' . $excludeXPath : '');
        foreach ($this->elements($removedXPath) as $element) {
            $element->parentNode?->removeChild($element);
        }
        $elements = $this->elements($contentXPath);
        if ($elements === []) {
            return null;
        }
        $text = '';
        foreach ($elements as $element) {
            if (!self::isInside($element, $elements)) {
                $text .= ' ' . self::text($element);
            }
        }

        return self::normalizeWhitespace($text);
    }

    private function metaContent(string $name): string
    {
        foreach ($this->elements('//meta[@name][@content]') as $meta) {
            if (strtolower(trim($meta->getAttribute('name'))) === $name) {
                return $meta->getAttribute('content');
            }
        }

        return '';
    }

    /**
     * @return list<\DOMElement>
     */
    private function elements(string $xPath): array
    {
        $elements = [];
        foreach ($this->xPath->query($xPath) ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    /**
     * @param list<\DOMElement> $elements
     */
    private static function isInside(\DOMNode $node, array $elements): bool
    {
        for ($parent = $node->parentNode; $parent instanceof \DOMNode; $parent = $parent->parentNode) {
            if (in_array($parent, $elements, true)) {
                return true;
            }
        }

        return false;
    }

    private static function text(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return $node->data;
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::text($child);
        }

        return in_array(strtolower($node->nodeName), self::INLINE_ELEMENTS, true) ? $text : ' ' . $text . ' ';
    }

    private static function normalizeWhitespace(string $text): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
