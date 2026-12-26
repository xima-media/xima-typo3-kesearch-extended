<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\WordParts;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;
use Xima\XimaTypo3KesearchExtended\WordParts\WordParts;

final class WordPartsTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;
    use WordPartsTrait;

    private const BEGINNING_MATCHES = ['Burg Rabenstein', 'Burg und Wehrturm', 'Burgfest am Turmplatz', 'Burgführung', 'Stadtmuseum'];

    private const INSIDE_MATCHES = ['Hamburg', 'Wasserburg'];

    protected array $testExtensionsToLoad = [
        'georgringer/news',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST'], $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ke_search']['enableExplicitAnd']);
        $this->switchWordParts(false);
        $this->deleteSites();
        parent::tearDown();
    }

    #[Test]
    public function storedWordPartsDoNotChangeTheResultsWhileSwitchedOff(): void
    {
        $this->importWordPartsIndex();

        $scores = $this->searchScores('burg');

        self::assertSame(self::BEGINNING_MATCHES, $this->sorted(array_keys($scores)));
        self::assertSame($this->withoutExtension(fn (): array => $this->searchScores('burg')), $scores);
    }

    #[Test]
    public function searchWordFindsWordsThatContainItBelowTheMatchesInTheirOrder(): void
    {
        $this->importWordPartsIndex();
        $nativeOrder = array_keys($this->searchScores('burg'));
        $this->switchWordParts(true);

        $titles = array_keys($this->searchScores('burg'));

        self::assertSame($nativeOrder, array_slice($titles, 0, count(self::BEGINNING_MATCHES)));
        self::assertSame(self::INSIDE_MATCHES, $this->sorted(array_slice($titles, count(self::BEGINNING_MATCHES))));
    }

    #[Test]
    #[DataProvider('otherKeywordsBoostProvider')]
    public function searchStaysWithoutWordPartsWhereTheStorageFolderFollowsAnotherKeywordsBoost(bool $storageSiteBoost, bool $requestSiteBoost): void
    {
        $this->importWordPartsIndex();
        $this->createSite('storage', 1, [FeatureSettings::BOOST_KEYWORDS => $storageSiteBoost]);
        $this->setRequestSite($this->createSite('searching', 2, [FeatureSettings::BOOST_KEYWORDS => $requestSiteBoost]));
        $this->switchWordParts(true);

        self::assertSame(self::BEGINNING_MATCHES, $this->sorted(array_keys($this->searchScores('burg'))));
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function otherKeywordsBoostProvider(): array
    {
        return [
            'only the storage folder boosts keywords' => [true, false],
            'only the searching site boosts keywords' => [false, true],
        ];
    }

    /**
     * "Burg und Wehrturm" has the whole word "Burg" in title and text, which
     * ke_search scores high, but "turm" only inside a word. With all words
     * required, only "Burgfest am Turmplatz" matches both at their beginning.
     */
    #[Test]
    public function matchOfAllWordsAtTheirBeginningOutranksAWholeWordWithAnInsideMatch(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ke_search']['enableExplicitAnd'] = '1';
        $this->importWordPartsIndex();
        self::assertSame(['Burgfest am Turmplatz'], array_keys($this->searchScores('burg turm')));
        $this->switchWordParts(true);

        $scores = $this->searchScores('burg turm');

        self::assertSame('Burgfest am Turmplatz', array_key_first($scores));
        self::assertSame(['Burg und Wehrturm', 'Burgfest am Turmplatz'], $this->sorted(array_keys($scores)));
    }

    #[Test]
    public function facetsCountTheInsideMatches(): void
    {
        $this->importWordPartsIndex();
        $this->switchWordParts(true);

        self::assertSame(['castle' => 3, 'city' => 1, 'tour' => 3], $this->tagCounts('burg'));
    }

    #[Test]
    public function indexingStoresNoWordPartsWhileSwitchedOff(): void
    {
        $this->indexKeywordsFixture([]);

        self::assertSame([''], array_values(array_unique($this->storedWordParts())));
    }

    #[Test]
    public function indexingStoresTheTextsAndTheirWordParts(): void
    {
        $this->switchWordParts(true);
        $this->indexKeywordsFixture([]);

        $tradeFair = $this->storedWordParts()['Trade fair'];
        self::assertStringContainsString('Trade fair', $tradeFair);
        self::assertStringContainsString(' alls ', $tradeFair . ' ');
        self::assertStringNotContainsString('hibition', $tradeFair);
    }

    #[Test]
    public function indexingStoresTheKeywordsWhereTheyFindResults(): void
    {
        $this->switchWordParts(true);
        $this->indexKeywordsFixture([FeatureSettings::BOOST_KEYWORDS => true]);

        self::assertStringContainsString(' hibition', $this->storedWordParts()['Trade fair']);
    }

    #[Test]
    public function indexingWorksUntilTheSchemaHasTheWordParts(): void
    {
        $this->switchWordParts(true);
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tx_kesearch_index');
        $connection->executeStatement(sprintf('ALTER TABLE tx_kesearch_index DROP INDEX %s, DROP COLUMN %s', IndexSchema::WORD_PARTS_INDEX, WordParts::COLUMN));
        try {
            $this->indexKeywordsFixture([]);
            $titles = $connection->select(['title'], 'tx_kesearch_index')->fetchFirstColumn();
        } finally {
            $connection->executeStatement(sprintf('ALTER TABLE tx_kesearch_index ADD %2$s longtext, ADD FULLTEXT INDEX %1$s (%2$s)', IndexSchema::WORD_PARTS_INDEX, WordParts::COLUMN));
        }

        self::assertContains('Trade fair', $titles);
    }

    #[Test]
    public function fullIndexingAfterSwitchingOffRemovesTheWordParts(): void
    {
        $this->switchWordParts(true);
        $this->indexKeywordsFixture([]);
        self::assertNotContains('', $this->storedWordParts());

        $this->switchWordParts(false);
        GeneralUtility::makeInstance(IndexerRunner::class)->startIndexing(false);

        self::assertSame([''], array_values(array_unique($this->storedWordParts())));
    }

    private function importWordPartsIndex(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/word-parts.csv');
        $this->fillWordParts(false);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function indexKeywordsFixture(array $settings): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/keywords.csv');
        $this->createSite('word-parts-' . md5((string)json_encode($settings)), 1, $settings);
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        GeneralUtility::makeInstance(IndexerRunner::class)->startIndexing(false);
    }

    /**
     * @return array<string, string> stored word parts by title
     */
    private function storedWordParts(): array
    {
        $rows = $this->get(ConnectionPool::class)->getConnectionForTable('tx_kesearch_index')
            ->select(['title', WordParts::COLUMN], 'tx_kesearch_index')
            ->fetchAllAssociative();
        self::assertNotSame([], $rows);

        return array_column($rows, WordParts::COLUMN, 'title');
    }

    /**
     * @param list<string> $titles
     * @return list<string>
     */
    private function sorted(array $titles): array
    {
        sort($titles);

        return $titles;
    }
}
