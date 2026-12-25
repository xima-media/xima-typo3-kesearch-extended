<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai\Index;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Index\ContentChunker;

final class ContentChunkerTest extends UnitTestCase
{
    #[Test]
    public function aShortTextIsOneChunkBehindItsTitle(): void
    {
        self::assertSame(
            ["Library\n\nThe library lends books.\n\nIt opens at nine."],
            (new ContentChunker())->chunk(' Library ', "The   library\tlends books.\r\n\r\n\r\n  It opens at nine. "),
        );
    }

    #[Test]
    public function withoutTextThereIsNoChunk(): void
    {
        self::assertSame([], (new ContentChunker())->chunk(' ', " \n "));
    }

    #[Test]
    public function aTitleWithoutContentIsOneChunk(): void
    {
        self::assertSame(['Library'], (new ContentChunker())->chunk('Library', ''));
    }

    #[Test]
    public function aLongTextIsCutAtSentencesWithOverlap(): void
    {
        $sentences = [];
        for ($i = 1; $i <= 40; $i++) {
            $sentences[] = sprintf('Sentence number %02d tells something.', $i);
        }
        $text = implode(' ', $sentences);

        $chunks = (new ContentChunker(400, 50))->chunk('Report', $text);

        self::assertGreaterThan(3, count($chunks));
        foreach ($chunks as $index => $chunk) {
            self::assertLessThanOrEqual(400, mb_strlen($chunk));
            self::assertStringStartsWith("Report\n\n", $chunk);
            self::assertStringContainsString(' ' . substr($chunk, 8), ' ' . $text);
            if ($index < count($chunks) - 1) {
                self::assertStringEndsWith('tells something.', $chunk);
                $lastWords = substr($chunk, -30);
                self::assertStringContainsString($lastWords, $chunks[$index + 1]);
            }
        }
        self::assertStringEndsWith('Sentence number 40 tells something.', $chunks[count($chunks) - 1]);
    }

    #[Test]
    public function aTextWithoutBoundariesIsCutAnyway(): void
    {
        $chunks = (new ContentChunker(100, 10))->chunk('', str_repeat('ä', 450));

        self::assertSame(str_repeat('ä', 100), $chunks[0]);
        self::assertSame(450 + 10 * (count($chunks) - 1), array_sum(array_map(mb_strlen(...), $chunks)));
    }

    #[Test]
    public function aLongTitleTakesAQuarterOfTheChunkAtMost(): void
    {
        $chunks = (new ContentChunker(400, 50))->chunk(str_repeat('t', 300), str_repeat('word ', 200));

        self::assertStringStartsWith(str_repeat('t', 100) . "\n\nword", $chunks[0]);
        self::assertLessThanOrEqual(400, mb_strlen($chunks[0]));
    }
}
