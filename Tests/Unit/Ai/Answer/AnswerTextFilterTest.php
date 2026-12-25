<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai\Answer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerSource;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerTextFilter;

final class AnswerTextFilterTest extends UnitTestCase
{
    #[Test]
    public function escapesTheTextOfTheModel(): void
    {
        self::assertSame(
            'Use &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;quotes&quot; &apos;here&apos;',
            $this->filter('Use <script>alert(1)</script> & "quotes" \'here\''),
        );
    }

    #[Test]
    public function linksCitationsToTheirSource(): void
    {
        self::assertSame(
            'Opening hours [<a href="https://example.com/hours">[1]</a>] are on the contact page <a href="/contact?a=1&amp;b=&quot;2&quot;">[2]</a>.',
            $this->filter('Opening hours [[1]] are on the contact page [2].'),
        );
    }

    #[Test]
    public function linksNothingButTheSources(): void
    {
        $sources = [
            new AnswerSource('Hours', 'https://example.com/hours', ''),
            new AnswerSource('Script', 'javascript:alert(1)', ''),
            new AnswerSource('Other host', '//attacker.example/', ''),
        ];

        self::assertSame(
            'See click here,   www and [x] or []    . <a href="https://example.com/hours">[1]</a>',
            $this->filter('See [click here](https://attacker.example/phish), https://attacker.example/a, www.attacker.example/b www and [x] or [] [0] [4] [2] [3]. [1]', $sources),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function textsSplitAnywhere(): iterable
    {
        yield 'citations and links' => ['Answer [1] with [text in brackets](https://attacker.example/x) and https://attacker.example/y [2]'];
        yield 'brackets without a link' => ['A [note] (aside) and [unclosed bracket text'];
        yield 'markup and multibyte text' => ["<b>Öffnungszeiten</b> für Gäste [1]\n\tsiehe „Kontakt“ www.attacker.example"];
    }

    #[Test]
    #[DataProvider('textsSplitAnywhere')]
    public function aTextSplitIntoChunksGivesTheSameResult(string $text): void
    {
        $filter = new AnswerTextFilter($this->sources());
        $html = '';
        foreach (str_split($text) as $byte) {
            $html .= $filter->push($byte);
        }
        $html .= $filter->finish();

        self::assertSame($this->filter($text), $html);
    }

    #[Test]
    public function holdsBackNoMoreThanAnUnfinishedWord(): void
    {
        $filter = new AnswerTextFilter($this->sources());

        self::assertSame('The opening ', $filter->push('The opening hou'));
        self::assertSame('hours are ', $filter->push('rs are [1'));
        self::assertSame('<a href="https://example.com/hours">[1]</a>.', $filter->push('].') . $filter->finish());
    }

    #[Test]
    public function releasesAnOverlongUnfinishedLink(): void
    {
        $filter = new AnswerTextFilter($this->sources());
        $text = '[' . str_repeat('a', 600);

        self::assertSame($text, $filter->push($text));
    }

    /**
     * @param list<AnswerSource>|null $sources
     */
    private function filter(string $text, ?array $sources = null): string
    {
        $filter = new AnswerTextFilter($sources ?? $this->sources());

        return $filter->push($text) . $filter->finish();
    }

    /**
     * @return list<AnswerSource>
     */
    private function sources(): array
    {
        return [
            new AnswerSource('Opening hours', 'https://example.com/hours', 'Open daily.'),
            new AnswerSource('Contact', '/contact?a=1&b="2"', 'Call us.'),
        ];
    }
}
