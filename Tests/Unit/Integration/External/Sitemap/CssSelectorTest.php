<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Integration\External\Sitemap;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Integration\External\InvalidSourceConfigurationException;
use Xima\XimaTypo3KesearchExtended\Integration\External\Sitemap\CssSelector;

final class CssSelectorTest extends UnitTestCase
{
    private const HTML = <<<'HTML'
        <html><body>
        <main id="content" class="page wide"><article data-type="news"><p>A</p></article><div><p>B</p></div></main>
        <nav class="menu"><p>C</p></nav>
        <footer><p data-type='x"y'>D</p></footer>
        </body></html>
        HTML;

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function selectors(): array
    {
        return [
            'type' => ['p', ['A', 'B', 'C', 'D']],
            'id' => ['#content', ['AB']],
            'class of several' => ['.wide', ['AB']],
            'type and class' => ['nav.menu', ['C']],
            'no partial class' => ['.wid', []],
            'attribute' => ['[data-type]', ['A', 'D']],
            'attribute value' => ['[data-type="news"]', ['A']],
            'attribute value with quote' => ["[data-type='x\"y']", ['D']],
            'unquoted attribute value' => ['article[data-type=news]', ['A']],
            'descendant' => ['main p', ['A', 'B']],
            'child' => ['main > div > p', ['B']],
            'child without spaces' => ['main>article', ['A']],
            'list' => ['nav, footer', ['C', 'D']],
            'universal' => ['main > *', ['A', 'B']],
            'uppercase type' => ['NAV', ['C']],
        ];
    }

    /**
     * @param list<string> $texts
     */
    #[Test]
    #[DataProvider('selectors')]
    public function selectorMatchesLikeInCss(string $selector, array $texts): void
    {
        $document = new \DOMDocument();
        $document->loadHTML(self::HTML, LIBXML_NOERROR | LIBXML_NOWARNING);

        $nodes = (new \DOMXPath($document))->query(CssSelector::toXPath($selector, 'content_selector'));

        self::assertNotFalse($nodes);
        $matchedTexts = [];
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $matchedTexts[] = trim($node->textContent);
            }
        }
        self::assertSame($texts, $matchedTexts);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsupportedSelectors(): array
    {
        return [
            'empty' => [''],
            'pseudo class' => ['p:first-child'],
            'sibling' => ['h1 + p'],
            'attribute operator' => ['[class~="page"]'],
            'trailing comma' => ['main,'],
            'trailing combinator' => ['main >'],
            'two compounds without combinator' => ['p*'],
            'XPath' => ['//main'],
            'closing quote missing' => ['[data-type="news]'],
        ];
    }

    #[Test]
    #[DataProvider('unsupportedSelectors')]
    public function unsupportedSelectorIsRejected(string $selector): void
    {
        $this->expectException(InvalidSourceConfigurationException::class);
        $this->expectExceptionCode(1798300301);

        CssSelector::toXPath($selector, 'content_selector');
    }
}
