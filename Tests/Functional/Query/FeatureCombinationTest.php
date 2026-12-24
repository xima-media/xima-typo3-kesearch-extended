<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Query;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;

/**
 * Synonyms, keywords and the ranking factor all change the same query. Every
 * combination of them, with and without a facet and a date filter, has to find
 * what each feature finds alone and count the facets of exactly these results.
 */
final class FeatureCombinationTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;

    private const SEARCH_WORD = 'notebook';

    private const TYPE_FILTER = 1;

    private const DATE_FILTER = 2;

    private const FOUND_BY_TEXT = ['Notebook fair', 'Shoulder bag'];

    private const FOUND_BY_SYNONYM = ['Laptop workshop', 'Office laptop'];

    private const FOUND_BY_KEYWORD = ['Docking station'];

    private const WITH_KEYWORD = ['Docking station', 'Shoulder bag'];

    private const PRODUCTS = ['Docking station', 'Office laptop', 'Shoulder bag'];

    private const IN_DATE_RANGE = ['Docking station', 'Notebook fair', 'Office laptop'];

    private const RANKING_FACTORS = ['Docking station' => 0.5, 'Laptop workshop' => 1.0, 'Notebook fair' => 1.0, 'Office laptop' => 3.0, 'Shoulder bag' => 4.0];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/combinations.csv');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /**
     * @return \Generator<string, array{bool, bool, bool, bool, bool}>
     */
    public static function combinationProvider(): \Generator
    {
        $names = ['synonyms', 'keywords', 'ranking factor', 'facet', 'date filter'];
        for ($combination = 0; $combination < 2 ** count($names); $combination++) {
            $switches = array_map(static fn (int $bit): bool => ($combination >> $bit & 1) === 1, array_keys($names));
            $enabled = array_keys(array_filter(array_combine($names, $switches)));
            yield ($enabled === [] ? 'nothing' : implode(' + ', $enabled)) => $switches;
        }
    }

    #[Test]
    #[DataProvider('combinationProvider')]
    public function combinationFindsWhatEachFeatureFinds(bool $synonyms, bool $keywords, bool $rankingFactor, bool $facet, bool $dateFilter): void
    {
        $filter = $this->filter($facet, $dateFilter);
        $this->enableFeatures($synonyms, $keywords, $rankingFactor);

        $results = $this->searchResults(self::SEARCH_WORD, $filter);
        $titles = array_keys($results);
        sort($titles);

        self::assertSame($this->expectedTitles($synonyms, $keywords, $facet, $dateFilter), $titles);
        self::assertSame($this->countTags($results), $this->tagCounts(self::SEARCH_WORD, $filter), 'Facet counts');
    }

    #[Test]
    #[DataProvider('combinationProvider')]
    public function combinationSortsByTheBoostedAndWeightedScore(bool $synonyms, bool $keywords, bool $rankingFactor, bool $facet, bool $dateFilter): void
    {
        $filter = $this->filter($facet, $dateFilter);
        $this->enableFeatures($synonyms, $keywords, $rankingFactor);
        $scores = $this->searchScores(self::SEARCH_WORD, $filter);

        $sortedScores = $scores;
        arsort($sortedScores);
        self::assertSame(array_keys($sortedScores), array_keys($scores), 'Results are sorted by score');

        if ($rankingFactor) {
            $this->enableFeatures($synonyms, $keywords, false);
            $unweightedScores = $this->searchScores(self::SEARCH_WORD, $filter);
            foreach ($scores as $title => $score) {
                self::assertEqualsWithDelta(self::RANKING_FACTORS[$title] * $unweightedScores[$title], $score, 0.0001, $title);
            }
        }

        // Keywords also extend the columns that ke_search scores, so only a weight of 0 isolates the boost.
        if ($keywords) {
            $this->enableFeatures($synonyms, true, $rankingFactor, 0.0);
            $unboostedScores = $this->searchScores(self::SEARCH_WORD, $filter);
            foreach ($scores as $title => $score) {
                if (in_array($title, self::WITH_KEYWORD, true)) {
                    self::assertGreaterThan($unboostedScores[$title], $score, $title);
                } else {
                    self::assertEqualsWithDelta($unboostedScores[$title], $score, 0.0001, $title);
                }
            }
        }

        if (!$synonyms && !$keywords && !$rankingFactor) {
            self::assertSame($this->withoutExtension(fn (): array => $this->searchScores(self::SEARCH_WORD, $filter)), $scores);
        }
    }

    private function enableFeatures(bool $synonyms, bool $keywords, bool $rankingFactor, float $keywordsWeight = 2.0): void
    {
        $this->setRequestSite($this->createSite(
            sprintf('combination-%d%d%d-%d', $synonyms, $keywords, $rankingFactor, $keywordsWeight),
            1,
            [
                FeatureSettings::SYNONYMS => $synonyms,
                FeatureSettings::BOOST_KEYWORDS => $keywords,
                FeatureSettings::BOOST_KEYWORDS_WEIGHT => $keywordsWeight,
                FeatureSettings::RANKING_FACTOR => $rankingFactor,
            ]
        ));
    }

    /**
     * @return array<int, string|array<string, string>>
     */
    private function filter(bool $facet, bool $dateFilter): array
    {
        $filter = [];
        if ($facet) {
            $filter[self::TYPE_FILTER] = 'product';
        }
        if ($dateFilter) {
            $filter[self::DATE_FILTER] = ['start' => '2026-01-01', 'end' => '2026-06-30'];
        }

        return $filter;
    }

    /**
     * @return list<string>
     */
    private function expectedTitles(bool $synonyms, bool $keywords, bool $facet, bool $dateFilter): array
    {
        $titles = [
            ...self::FOUND_BY_TEXT,
            ...($synonyms ? self::FOUND_BY_SYNONYM : []),
            ...($keywords ? self::FOUND_BY_KEYWORD : []),
        ];
        if ($facet) {
            $titles = array_intersect($titles, self::PRODUCTS);
        }
        if ($dateFilter) {
            $titles = array_intersect($titles, self::IN_DATE_RANGE);
        }
        sort($titles);

        return $titles;
    }

    /**
     * @param array<string, array<string, mixed>> $results
     * @return array<string, int>
     */
    private function countTags(array $results): array
    {
        $tagCounts = [];
        foreach ($results as $row) {
            foreach (array_filter(explode(',', str_replace('#', '', (string)$row['tags']))) as $tag) {
                $tagCounts[$tag] = ($tagCounts[$tag] ?? 0) + 1;
            }
        }
        ksort($tagCounts);

        return $tagCounts;
    }
}
