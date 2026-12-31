<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ranking;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Ranking\FreshnessModifier;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\WordParts\WordPartsTrait;
use Xima\XimaTypo3KesearchExtended\WordParts\WordPartsQuery;

/**
 * "notebook" finds "Notebook fair" (uid 1) before "Shoulder bag" (uid 2).
 */
final class FreshnessTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;
    use WordPartsTrait;

    private const INDEX = 'tx_kesearch_index';

    private const DAY = 86400;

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
        $this->switchWordParts(false);
        $this->deleteSites();
        parent::tearDown();
    }

    #[Test]
    public function withoutEntriesTheResultsStayThoseOfKeSearch(): void
    {
        $this->useFreshness([]);

        self::assertSame(
            $this->withoutExtension(fn (): array => $this->searchResults('notebook')),
            $this->searchResults('notebook'),
        );
    }

    #[Test]
    public function olderResultsMoveDown(): void
    {
        $this->setAge(1, 400);
        $this->setAge(2, 0);
        $this->useFreshness([]);
        self::assertSame(['Notebook fair', 'Shoulder bag'], array_keys($this->searchResults('notebook')));

        $this->useFreshness(['page half-life=30 minimum=0.01']);

        self::assertSame(['Shoulder bag', 'Notebook fair'], array_keys($this->searchResults('notebook')));
    }

    /**
     * @return array<string, array{int, float}>
     */
    public static function ageProvider(): array
    {
        return [
            'today' => [0, 1.0],
            'half a half-life' => [15, 0.7071],
            'one half-life' => [30, 0.5],
            'two half-lives' => [60, 0.25],
            'below the minimum' => [3000, 0.2],
            'in the future' => [-30, 1.0],
        ];
    }

    #[Test]
    #[DataProvider('ageProvider')]
    public function scoreHalvesPerHalfLifeDownToTheMinimum(int $ageInDays, float $expectedFactor): void
    {
        $this->setAge(1, $ageInDays);

        self::assertEqualsWithDelta($expectedFactor, $this->factorOf('Notebook fair', ['page half-life=30 minimum=0.2']), 0.0001);
    }

    #[Test]
    public function resultWithoutADateKeepsItsScore(): void
    {
        $this->updateIndex(1, ['sortdate' => 0]);

        self::assertSame(1.0, $this->factorOf('Notebook fair', ['page half-life=30']));
    }

    #[Test]
    public function resultOlderThanTheUnixEpochIsOld(): void
    {
        $this->updateIndex(1, ['sortdate' => -100 * self::DAY]);

        self::assertEqualsWithDelta(0.25, $this->factorOf('Notebook fair', ['page half-life=30']), 0.0001);
    }

    /**
     * @return array<string, array{string, list<string>, float}>
     */
    public static function typeProvider(): array
    {
        return [
            'other type' => ['page', ['news half-life=30'], 1.0],
            'entry per type' => ['news', ['page half-life=30', 'news half-life=60'], 0.7071],
            'files' => ['file:pdf', ['file half-life=30'], 0.5],
            'files of one kind first' => ['file:pdf', ['file half-life=30', 'file:pdf half-life=60'], 0.7071],
            'files of another kind' => ['file:docx', ['file:pdf half-life=30'], 1.0],
            'quote in the type' => ['page', ["pa'ge half-life=30", 'page half-life=30'], 0.5],
        ];
    }

    /**
     * @param list<string> $entries
     */
    #[Test]
    #[DataProvider('typeProvider')]
    public function entriesApplyToTheirIndexType(string $type, array $entries, float $expectedFactor): void
    {
        $this->setAge(1, 30);
        $this->updateIndex(1, ['type' => $type]);

        self::assertEqualsWithDelta($expectedFactor, $this->factorOf('Notebook fair', $entries), 0.0001);
    }

    #[Test]
    public function anotherDateColumnCanBeUsed(): void
    {
        $this->setAge(1, 0);
        $this->updateIndex(1, ['crdate' => $this->now() - 30 * self::DAY]);

        self::assertEqualsWithDelta(0.5, $this->factorOf('Notebook fair', ['page half-life=30 date=crdate']), 0.0001);
    }

    #[Test]
    public function dateColumnIsFoundRegardlessOfCase(): void
    {
        $this->setAge(1, 30);

        self::assertEqualsWithDelta(0.5, $this->factorOf('Notebook fair', ['page half-life=30 date=SortDate']), 0.0001);
    }

    #[Test]
    public function dateColumnOfAnotherExtensionCanBeUsed(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $connection->executeStatement('ALTER TABLE ' . self::INDEX . ' ADD `event.start-date` INT DEFAULT 0 NOT NULL');
        try {
            $connection->executeStatement('UPDATE ' . self::INDEX . ' SET `event.start-date` = ? WHERE uid = 1', [$this->now() - 30 * self::DAY]);

            self::assertEqualsWithDelta(0.5, $this->factorOf('Notebook fair', ['page half-life=30 date=event.start-date']), 0.0001);
        } finally {
            $connection->executeStatement('ALTER TABLE ' . self::INDEX . ' DROP COLUMN `event.start-date`');
        }
    }

    #[Test]
    public function entriesThatCannotBeUsedAreSkippedAndLoggedOnce(): void
    {
        $this->useFreshness(['page half-life=soon', 'page half-life=30 date=event_date', 'page half-life=30 date=title', 'page half-life=60']);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(3))->method('warning');
        $modifier = new FreshnessModifier(new FeatureSettings(), $this->get(IndexSchema::class), $this->get(ConnectionPool::class), $this->get(Context::class), $logger);

        $modifier->modifyScore('1', '');
        $expression = $modifier->modifyScore('1', '');

        self::assertSame(1, substr_count($expression, 'WHEN'));
        self::assertCount(2, $this->searchResults('notebook'));
    }

    #[Test]
    public function boostedAndWeightedScoreOfAllFeaturesLosesWeight(): void
    {
        $this->setAge(1, 0);
        $this->setAge(2, 30);
        $this->setAge(15, 15);
        $this->switchWordParts(true);
        $this->fillWordParts(true);
        $features = [FeatureSettings::BOOST_KEYWORDS => true, FeatureSettings::RANKING_FACTOR => true, FeatureSettings::SYNONYMS => true];
        $this->useFreshness([], $features);
        $before = $this->searchScores('notebook');
        $tagCounts = $this->tagCounts('notebook');

        $this->useFreshness(['page half-life=30 minimum=0.1'], $features);
        $after = $this->searchScores('notebook');

        self::assertCount(6, $after);
        self::assertSame($tagCounts, $this->tagCounts('notebook'));
        $lift = WordPartsQuery::BEGINNING_MATCH_SCORE;
        self::assertEqualsWithDelta($before['Notebook fair'], $after['Notebook fair'], 0.0001);
        self::assertEqualsWithDelta(($before['Shoulder bag'] - $lift) * 0.5 + $lift, $after['Shoulder bag'], 0.0001);
        self::assertEqualsWithDelta($before['Subnotebook sleeve'] * 0.7071, $after['Subnotebook sleeve'], 0.0001);
        self::assertSame('Subnotebook sleeve', array_key_last($after));
    }

    #[Test]
    public function pinnedResultsStayFirstHoweverOldTheyAre(): void
    {
        $this->setAge(1, 0);
        $this->setAge(2, 3000);
        $this->updateIndex(2, ['targetpid' => '102']);
        $this->getConnectionPool()->getConnectionForTable(PinnedResultRepository::TABLE)
            ->insert(PinnedResultRepository::TABLE, ['pid' => 20, 'phrases' => 'notebook', 'records' => 'pages_102']);

        $this->useFreshness(['page half-life=30 minimum=0']);

        self::assertSame(['Shoulder bag', 'Notebook fair'], array_keys($this->searchResults('notebook')));
    }

    #[Test]
    public function searchNeedsNoFurtherQueries(): void
    {
        $entries = ['page half-life=30', 'news half-life=30'];
        $numbers = [];
        foreach ([[], $entries] as $setting) {
            $this->useFreshness($setting);
            $this->searchResults('notebook');
            $before = $this->numberOfQueries();
            $this->searchResults('notebook');
            $numbers[] = $this->numberOfQueries() - $before;
        }

        self::assertGreaterThan(1, $numbers[0]);
        self::assertSame($numbers[0], $numbers[1]);
    }

    /**
     * @param list<string> $entries
     */
    private function factorOf(string $title, array $entries): float
    {
        $this->useFreshness([]);
        $scoreBefore = $this->searchScores('notebook')[$title];
        $this->useFreshness($entries);

        return $this->searchScores('notebook')[$title] / $scoreBefore;
    }

    /**
     * @param list<string> $entries
     * @param array<string, bool> $features
     */
    private function useFreshness(array $entries, array $features = []): void
    {
        $settings = $features + [
            FeatureSettings::RANKING_FACTOR => false,
            FeatureSettings::SYNONYMS => false,
            FeatureSettings::FRESHNESS_TYPES => $entries,
        ];
        $this->setRequestSite($this->createSite('freshness-' . substr(md5(serialize($settings)), 0, 8), 1, $settings));
    }

    private function setAge(int $indexUid, int $days): void
    {
        $this->updateIndex($indexUid, ['sortdate' => $this->now() - $days * self::DAY]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function updateIndex(int $uid, array $columns): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)->update(self::INDEX, $columns, ['uid' => $uid]);
    }

    private function now(): int
    {
        return (int)$this->get(Context::class)->getPropertyFromAspect('date', 'timestamp');
    }

    private function numberOfQueries(): int
    {
        return (int)$this->getConnectionPool()->getConnectionForTable(self::INDEX)
            ->executeQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetchAllKeyValue()['Questions'];
    }
}
