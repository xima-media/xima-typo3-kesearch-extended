<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Measurement;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Tests\Measurement\MeasurementCorpus;

final class MeasurementCorpusTest extends UnitTestCase
{
    /**
     * ke_search ignores words below its default searchWordLength of 4 and finds the
     * others as prefixes.
     */
    private const SEARCH_WORD_LENGTH = 4;

    #[Test]
    public function everyExpectedRecordIsInTheCorpus(): void
    {
        $titles = array_column(MeasurementCorpus::records(), 'title');
        self::assertSame($titles, array_unique($titles));
        foreach (MeasurementCorpus::queries() as $query) {
            if ($query['expected'] !== '') {
                self::assertContains($query['expected'], $titles, $query['query']);
            }
        }
    }

    #[Test]
    public function theKeywordSearchCannotFindTheExpectedRecord(): void
    {
        $records = array_column(MeasurementCorpus::records(), null, 'title');
        foreach (MeasurementCorpus::queries() as $query) {
            if ($query['expected'] === '') {
                continue;
            }
            $record = $records[$query['expected']];
            $recordWords = $this->words($record['title'] . ' ' . $record['content']);
            foreach ($this->words($query['query']) as $searchWord) {
                if (mb_strlen($searchWord) < self::SEARCH_WORD_LENGTH) {
                    continue;
                }
                foreach ($recordWords as $recordWord) {
                    self::assertStringStartsNotWith($searchWord, $recordWord, sprintf('"%s" finds "%s"', $query['query'], $query['expected']));
                }
            }
        }
    }

    #[Test]
    public function searchesWithoutExpectedRecordAreThere(): void
    {
        self::assertContains('', array_column(MeasurementCorpus::queries(), 'expected'));
    }

    /**
     * @return list<string>
     */
    private function words(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
