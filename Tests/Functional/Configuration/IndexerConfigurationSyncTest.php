<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use Tpwd\KeSearch\IndexerConfiguration\IndexerConfigurationProviderInterface;
use Tpwd\KeSearch\Service\IndexerConfigurationService;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerLock;
use Xima\XimaTypo3KesearchExtended\Integration\External\SourceConfiguration;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtection;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtectionRegistry;
use Xima\XimaTypo3KesearchExtended\Suggestion\Vocabulary;
use Xima\XimaTypo3KesearchExtended\Suggestion\VocabularyBuilder;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\OverlappingSaveHook;

final class IndexerConfigurationSyncTest extends FunctionalTestCase
{
    use SiteTrait;

    private const PAGES = <<<'YAML'
        indexer_configurations:
          pages:
            title: 'Pages'
            type: page
            startingpoints_recursive: '@root'
            index_page_doctypes: 1
            content_fields: bodytext
            contenttypes: [text]
        YAML;

    private const TABLE = 'tx_kesearch_indexerconfig';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $this->insert('tt_content', ['pid' => 1, 'CType' => 'text', 'header' => 'Notebook', 'bodytext' => 'Notebook']);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function fileConfigurationIsIndexedWithItsTagAndRankingFactor(): void
    {
        $this->createSiteWithFile(implode("\n", [
            self::PAGES,
            '    filteroption: news',
            '    ranking_factor: 1.5',
            "    custom_option: 'kept'",
            '  docs:',
            "    title: 'Documentation'",
            '    type: kesearch_extended_external',
            '    adapter: sitemap',
            "    source_url: 'https://docs.example.org/sitemap.xml'",
            'filters:',
            '  topic:',
            "    title: 'Topic'",
            '    options:',
            "      news: { title: 'News' }",
        ]));

        $output = $this->sync();

        self::assertStringContainsString('created: indexer configuration pages', $output);
        self::assertStringContainsString('next full indexing run', $output);
        self::assertSame([], $this->rows(self::TABLE));

        [$docs, $pages] = $this->configurations();
        self::assertSame(
            ['main.pages', 'yaml', 'typo3conf/sites/main/kesearch/search.yaml', '20', '1', 'kept'],
            [$pages['identifier'], $pages['source'], $pages['sourceFile'], $pages['storagepid'], $pages['startingpoints_recursive'], $pages['custom_option']]
        );
        self::assertSame((int)$this->rows('tx_kesearch_filteroptions')[0]['uid'], $pages['filteroption']);
        $external = SourceConfiguration::fromIndexerConfiguration($docs);
        self::assertSame(['external_main.docs', 'https://docs.example.org/sitemap.xml', 20], [$external->getRecordType(), $external->sourceUrl, $external->storagePid]);

        // Indexing the external source would request it.
        $this->writeFile(str_replace("title: 'Documentation'", "title: 'Documentation'\n    disabled: true", $this->readFile()));
        $this->sync();
        $this->index();

        $rows = $this->rows('tx_kesearch_index');
        self::assertSame([20], array_values(array_unique(array_column($rows, 'pid'))));
        self::assertSame([['#news#', 1.5]], array_map(static fn (array $row): array => [$row['tags'], (float)$row[RankingField::FACTOR]], $rows));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function wholeValuedFloatOptionStaysAFloat(): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    custom_threshold: 1.0\n    custom_limit: 1");
        $this->sync();

        [$configuration] = $this->configurations();
        self::assertSame([1.0, 1], [$configuration['custom_threshold'], $configuration['custom_limit']]);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function brokenFileKeepsTheLastValidConfiguration(): void
    {
        $this->createSiteWithFile(self::PAGES);
        $this->sync();

        foreach (["indexer_configurations:\n  pages: [", self::PAGES . "\n    ranking_factor: 11", ''] as $content) {
            $this->writeFile($content);
            $output = $this->sync(expectedExitCode: $content === '' ? 0 : 1);
            $titles = array_column($this->configurations(), 'title');
            // An empty file is valid: it removes the definition.
            self::assertSame($content === '' ? [] : ['Pages'], $titles, $output);
        }
        self::assertStringContainsString('removed: indexer configuration pages', $output);
    }

    #[Test]
    public function sameRecordIsHiddenAndLinkedInsteadOfIndexedTwice(): void
    {
        $this->addRecord(5, ['title' => 'By hand']);
        $this->createSiteWithFile(self::PAGES);

        self::assertStringContainsString('would be adopted: indexer configuration pages (uid 5)', $this->sync(['--dry-run' => true]));
        self::assertSame(0, $this->rows(self::TABLE)[0]['hidden']);

        self::assertStringContainsString('adopted: indexer configuration pages (uid 5)', $this->sync());

        $record = $this->rows(self::TABLE)[0];
        self::assertSame([1, 'By hand'], [$record['hidden'], $record['title']]);
        self::assertSame(['main.pages'], array_column($this->configurations(), 'identifier'));
        $this->index();
        self::assertCount(1, $this->rows('tx_kesearch_index'));
        self::assertStringContainsString('Nothing to change.', $this->sync());

        $this->update(5, ['hidden' => 0]);
        $this->writeFile(self::PAGES . "\n");
        self::assertStringContainsString('repaired: indexer configuration pages (uid 5)', $this->sync());
        self::assertSame(1, $this->rows(self::TABLE)[0]['hidden']);

        $this->writeFile('indexer_configurations: {}');
        $this->sync();
        self::assertSame([], $this->configurations());
        self::assertSame(1, $this->rows(self::TABLE)[0]['hidden']);
    }

    /**
     * @return array<string, array{array<string, int|string>}>
     */
    public static function nearMatchProvider(): array
    {
        return [
            'other content types' => [['contenttypes' => 'text,header']],
            'ranking factor set in the backend' => [[RankingField::FACTOR => '2.00']],
            'restricted content' => [['index_content_with_restrictions' => 'yes']],
        ];
    }

    /**
     * @param array<string, int|string> $columns
     */
    #[Test]
    #[DataProvider('nearMatchProvider')]
    public function nearMatchOfTheSameScopeIsAnErrorNamingTheUid(array $columns): void
    {
        $this->addRecord(5, $columns);
        $this->createSiteWithFile(self::PAGES);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('indexer_configurations.pages: The indexer configuration with uid 5 indexes the same', $output);
        self::assertSame([], $this->configurations('yaml'));
        self::assertSame(0, $this->rows(self::TABLE)[0]['hidden']);
    }

    #[Test]
    public function recordsOfOtherScopesAndFoldersStayUntouched(): void
    {
        $this->addRecord(5, ['startingpoints_recursive' => '30']);
        $this->addRecord(6, ['storagepid' => '30']);
        $this->createSiteWithFile(self::PAGES);

        self::assertStringContainsString('created: indexer configuration pages', $this->sync());
        self::assertSame([0, 0], array_column($this->rows(self::TABLE), 'hidden'));
    }

    #[Test]
    public function twoSameRecordsNeedReplaces(): void
    {
        $this->addRecord(5);
        $this->addRecord(6);
        $this->createSiteWithFile(self::PAGES);

        self::assertStringContainsString('choose one of the uids 5, 6 with "replaces"', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function replacesHidesTheRecordWithoutWritingIt(): void
    {
        $this->addRecord(5, ['contenttypes' => 'header', 'title' => 'By hand']);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");

        self::assertStringContainsString('adopted: indexer configuration pages (uid 5)', $this->sync());

        $record = $this->rows(self::TABLE)[0];
        self::assertSame([1, 'header', 'By hand'], [$record['hidden'], $record['contenttypes'], $record['title']]);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function renamedDefinitionKeepsTheReplacedRecord(): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();

        $this->writeFile(str_replace('  pages:', '  renamed:', self::PAGES) . "\n    replaces: 5");
        $this->sync();

        self::assertSame(['main.renamed'], array_column($this->configurations(), 'identifier'));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function replacesRejectsARecordOfAnotherFolder(): void
    {
        $this->addRecord(5, ['storagepid' => '30']);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");

        self::assertStringContainsString('There is no indexer configuration with uid 5', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function newsRecordIsAdoptedWithTheSameCategoriesOnly(): void
    {
        $this->addRecord(5, ['type' => 'news', 'startingpoints_recursive' => '', 'sysfolder' => '20', 'index_page_doctypes' => '', 'content_fields' => '', 'contenttypes' => '', 'index_news_category_mode' => 2]);
        $this->insert('sys_category_record_mm', ['uid_local' => 3, 'uid_foreign' => 5, 'tablenames' => self::TABLE, 'fieldname' => 'index_extnews_category_selection']);
        $news = "indexer_configurations:\n  news:\n    title: News\n    type: news\n    sysfolder: '@storage'\n    index_extnews_category_selection: ";

        $this->createSiteWithFile($news . '[4]');
        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));

        $this->writeFile($news . '[3]');
        self::assertStringContainsString('adopted: indexer configuration news (uid 5)', $this->sync());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidDefinitionProvider(): array
    {
        return [
            'ranking too high' => ['ranking_factor: 10.5', 'ranking_factor: Expected a number from 0.1 to 10.'],
            'ranking too low' => ['ranking_factor: 0', 'ranking_factor: Expected a number from 0.1 to 10.'],
            'raw ranking column' => [RankingField::FACTOR . ': 2', 'The name is reserved.'],
            'reserved name' => ['source: x', 'source: The name is reserved.'],
            'nested custom option' => ['custom: { a: 1 }', 'custom: Expected a single value.'],
            'filter option uid' => ['filteroption: 2', 'filteroption: Expected the tag of a filter option'],
            'unknown tag' => ['filteroption: other', 'filteroption: Expected the tag of a filter option'],
            'foreign storage folder' => ['storagepid: 30', 'storagepid: The index is always stored in the storage folder'],
            'restriction typo' => ['index_content_with_restrictions: maybe', 'index_content_with_restrictions: Expected one of yes, no.'],
            'missing page' => ['single_pages: [999]', 'single_pages: Page 999 does not exist.'],
        ];
    }

    #[Test]
    #[DataProvider('invalidDefinitionProvider')]
    public function invalidDefinitionWritesNothing(string $line, string $expectedError): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    " . $line);

        self::assertStringContainsString($expectedError, $this->sync(expectedExitCode: 1));
        self::assertSame([], $this->configurations());
    }

    #[Test]
    public function protectedPageContentOfAFileConfigurationStaysOutOfTheVocabulary(): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'page', 'title' => 'Secretword', 'fe_group' => '']);

        self::assertSame(['records' => 0, 'words' => 0], $this->get(VocabularyBuilder::class)->build());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function endOfProtectionProvider(): array
    {
        $pages = self::PAGES;

        return [
            'switched to unrestricted' => [$pages . "\n    index_content_with_restrictions: false"],
            'disabled' => [$pages . "\n    disabled: true"],
            'removed' => ['indexer_configurations: {}'],
        ];
    }

    #[Test]
    #[DataProvider('endOfProtectionProvider')]
    public function protectedPageRowsStayOutOfTheVocabularyUntilIndexedAgain(string $content): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'page', 'title' => 'Secretword', 'fe_group' => '', 'tstamp' => time() - 60]);

        $this->writeFile($content);
        $this->sync();
        $since = $this->unprotectedSince();
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->update('tx_kesearch_index', ['tstamp' => $since], ['pid' => 20]);
        self::assertSame(0, $this->get(VocabularyBuilder::class)->build()['records']);

        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->update('tx_kesearch_index', ['tstamp' => $since + 1], ['pid' => 20]);
        self::assertSame(1, $this->get(VocabularyBuilder::class)->build()['records']);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function takeoverOfAProtectedRecordProvider(): array
    {
        $unrestricted = self::PAGES . "\n    replaces: 5";

        return [
            'by an unrestricted definition' => [[$unrestricted]],
            'by a protected definition that is switched off later' => [[self::PAGES . "\n    index_content_with_restrictions: true", self::PAGES]],
            'by a protected definition that is removed later' => [[self::PAGES . "\n    index_content_with_restrictions: true", 'indexer_configurations: {}']],
        ];
    }

    /**
     * @param list<string> $contents of the file, one after another
     */
    #[Test]
    #[DataProvider('takeoverOfAProtectedRecordProvider')]
    public function wordsOfAFolderReturnOnceItIsIndexedAfterTheTakeoverOfAProtectedRecord(array $contents): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'page', 'title' => 'Secretword', 'fe_group' => '']);
        $this->createSiteWithFile('');
        foreach ($contents as $content) {
            $this->writeFile($content);
            $this->sync();
        }

        $since = $this->unprotectedSince();
        self::assertSame(0, $this->vocabularyRecordsIndexedAt($since));
        self::assertSame(1, $this->vocabularyRecordsIndexedAt($since + 1));
    }

    #[Test]
    public function protectedRecordCannotBeReplacedByAnUnrestrictedDefinitionWhileTheIndexerRuns(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());

        self::assertStringContainsString('the indexer is running', $this->sync(expectedExitCode: 1));
        self::assertSame(0, $this->rows(self::TABLE)[0]['hidden']);
    }

    /**
     * @return array<string, array{list<array<string, int|string>>, string}>
     */
    public static function changeOfAReplacedRecordProvider(): array
    {
        $replacing = self::PAGES . "\n    replaces: 5";
        $visible = ['hidden' => 0, 'index_content_with_restrictions' => 'yes'];
        $unrestricted = ['hidden' => 1, 'index_content_with_restrictions' => 'no'];
        $other = str_replace(['  pages:', '@root'], ['  archive:', '30'], self::PAGES);

        return [
            'visible' => [[$visible], $replacing],
            'visible for a while' => [[$visible, ['hidden' => 1]], $replacing],
            'visible for a while, then the definition is removed' => [[$visible, ['hidden' => 1]], 'indexer_configurations: {}'],
            'visible for a while, then another one is replaced' => [[$visible, ['hidden' => 1]], self::PAGES . "\n    replaces: 6"],
            'visible for a while, then another definition is added' => [[$visible, $unrestricted], $other],
            'visible for a while, then switched to unrestricted' => [[$visible, $unrestricted], $replacing],
            'visible for a while, then switched to another type' => [[$visible, ['hidden' => 1, 'type' => 'file']], $replacing],
            'visible for a while, then moved to another folder' => [[$visible, ['hidden' => 1, 'storagepid' => '30']], self::PAGES],
            'visible for a while, then switched to unrestricted in two steps' => [[$visible, ['hidden' => 1], $unrestricted], $replacing],
            'visible and switched to unrestricted' => [[$visible, ['index_content_with_restrictions' => 'no']], $replacing],
            'visible for a while, then deleted' => [[$visible, []], self::PAGES],
        ];
    }

    /**
     * @param list<array<string, int|string>> $edits one after another, an empty one deletes the record
     */
    #[Test]
    #[DataProvider('changeOfAReplacedRecordProvider')]
    public function replacedProtectedRecordChangedByHandKeepsWordsOutUntilTheNextSyncAndIndexing(array $edits, string $content): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->addRecord(6, ['startingpoints_recursive' => '30']);
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        self::assertSame(1, $this->vocabularyRecordsIndexedAt(time() + 60));

        $this->edit(5, ...$edits);
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));

        $this->writeFile($content);
        $this->sync();
        $since = $this->unprotectedSince();
        self::assertSame(0, $this->vocabularyRecordsIndexedAt($since));
        self::assertSame(1, $this->vocabularyRecordsIndexedAt($since + 1));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function endOfALinkProvider(): array
    {
        $restricted = "\n    index_content_with_restrictions: true";

        return [
            'unrestricted definition removed' => ['', 'indexer_configurations: {}'],
            'protected definition removed' => [$restricted, 'indexer_configurations: {}'],
            'another record replaced' => ['', self::PAGES . "\n    replaces: 6"],
        ];
    }

    #[Test]
    #[DataProvider('endOfALinkProvider')]
    public function unrestrictedRecordUsedWithRestrictedContentAfterItsLinkEndedKeepsWordsOut(string $option, string $content): void
    {
        $this->addRecord(5);
        $this->addRecord(6, ['startingpoints_recursive' => '30']);
        $this->addPageRow(20);
        $this->addPageRow(30);
        $this->createSiteWithFile(self::PAGES . $option . "\n    replaces: 5");
        $this->sync();
        $this->writeFile($content);
        $this->sync();
        $indexedAt = time() + 60;
        self::assertSame(2, $this->vocabularyRecordsIndexedAt($indexedAt));

        $this->edit(
            5,
            ['hidden' => 0, 'index_content_with_restrictions' => 'yes'],
            ['storagepid' => '30'],
            ['hidden' => 1, 'index_content_with_restrictions' => 'no']
        );
        self::assertSame(0, $this->vocabularyRecordsIndexedAt($indexedAt));

        self::assertStringContainsString('Storage folder 20, 30 has no', $this->sync());
        self::assertSame(2, $this->vocabularyRecordsIndexedAt($indexedAt));
    }

    #[Test]
    public function editOfAnUnusedOrUnrestrictedRecordKeepsTheWords(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->addRecord(6, ['startingpoints_recursive' => '30']);
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();

        $this->edit(5, ['title' => 'Unused']);
        $this->edit(6, ['title' => 'Unrestricted'], ['hidden' => 1]);

        self::assertSame(1, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function editThatIsNotWrittenYetKeepsItsMarkWhenTheProtectionOfAFileEnds(): void
    {
        $this->addRecord(6, ['startingpoints_recursive' => '30', 'index_content_with_restrictions' => 'yes']);
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        $this->get(PageProtectionRegistry::class)->markAsEdited($this->rows(self::TABLE)[0]);

        $this->writeFile(self::PAGES);
        $this->sync();
        $this->update(6, ['hidden' => 1, 'index_content_with_restrictions' => 'no']);

        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function editThatIsNotWrittenYetKeepsItsMarkWhenAnUnusedProtectionEnds(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        $this->writeFile('indexer_configurations: {}');
        $this->sync();
        $this->edit(5, ['hidden' => 0], ['hidden' => 1]);
        // Visible again after the sync found the folder unused, before it holds the lock.
        $connection = $this->getConnectionPool()->getConnectionForTable(self::TABLE);
        $connection->executeStatement(
            'CREATE TRIGGER probe_enable AFTER INSERT ON sys_registry FOR EACH ROW'
            . ' UPDATE ' . self::TABLE . " SET hidden = 0 WHERE uid = 5 AND NEW.entry_key = 'startTimeOfIndexer'"
        );
        try {
            self::assertStringNotContainsString('Storage folder 20', $this->sync());
        } finally {
            $connection->executeStatement('DROP TRIGGER probe_enable');
        }
        self::assertSame(0, $this->rows(self::TABLE)[0]['hidden']);
        $this->update(5, ['hidden' => 1, 'index_content_with_restrictions' => 'no']);

        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function savedRecordMarksTheFoldersItProtectsBeforeAndAfter(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes', 'startingpoints_recursive' => '30']);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();

        $this->edit(5, ['storagepid' => '30']);

        self::assertSame([20, 30], array_keys($this->get(PageProtectionRegistry::class)->findEdited()));
    }

    #[Test]
    public function recordMovedWhileAnotherEditorHidesItMarksTheFolderItLeaves(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes', 'startingpoints_recursive' => '30']);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();
        $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['probe'] = OverlappingSaveHook::class;
        OverlappingSaveHook::$write = fn () => $this->update(5, ['storagepid' => '30']);

        try {
            $this->edit(5, ['hidden' => 1, 'index_content_with_restrictions' => 'no']);
        } finally {
            unset($GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['probe']);
            OverlappingSaveHook::$write = null;
        }

        self::assertSame([30], array_keys($this->get(PageProtectionRegistry::class)->findEdited()));
    }

    #[Test]
    public function recordHiddenByAnotherEditorRightAfterItsMoveKeepsWordsOut(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes', 'startingpoints_recursive' => '30']);
        $this->addPageRow(30);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();
        $records = null;

        $this->editWithOverlap(
            ['storagepid' => '30'],
            fn () => $this->sync(),
            function () use (&$records): void {
                // Another editor who has read the record before the move.
                $this->update(5, ['hidden' => 1, 'index_content_with_restrictions' => 'no']);
                $records ??= $this->vocabularyRecordsIndexedAt(time() + 60);
            }
        );
        self::assertSame(0, $records);
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));

        self::assertStringContainsString('Storage folder 20, 30 has no', $this->sync());
        self::assertSame(1, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function finishedSaveDoesNotFinishAnotherOneOfTheSameFolder(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes', 'startingpoints_recursive' => '30']);
        $this->addPageRow(30);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();

        $this->editWithOverlap(['storagepid' => '30'], function (): void {
            OverlappingSaveHook::$beforeWrite = null;
            $this->edit(5, ['storagepid' => '30'], ['hidden' => 1]);
            self::assertStringNotContainsString('30', $this->sync());
        });
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));

        self::assertStringContainsString('Storage folder 20, 30 has no', $this->sync());
        self::assertSame(1, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function saveWithoutAChangeIsFinished(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes', 'startingpoints_recursive' => '30']);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();

        $this->edit(5, ['storagepid' => '20']);

        $edited = $this->get(PageProtectionRegistry::class)->findEdited();
        self::assertSame([20], array_keys($edited));
        self::assertFalse(PageProtectionRegistry::isBeingSaved($edited[20]));
    }

    #[Test]
    public function repeatedSavesOfAConfigurationInUseLeaveOneMark(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes', 'startingpoints_recursive' => '30']);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();

        $this->edit(5, ['title' => 'First'], ['title' => 'Second'], ['title' => 'Second']);

        self::assertCount(1, $this->get(PageProtectionRegistry::class)->findEdited()[20]);
    }

    #[Test]
    public function unfinishedSaveKeepsItsMarkWhenTheProtectionOfAFileEnds(): void
    {
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        $registry = $this->get(PageProtectionRegistry::class);
        $save = $registry->startSave([20]);

        $this->writeFile(self::PAGES);
        $this->sync();
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));

        $registry->finishSave($save);
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));
        $this->sync();
        self::assertSame(1, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function abortedSaveKeepsWordsOutUntilItExpires(): void
    {
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();
        $this->get(PageProtectionRegistry::class)->startSave([20]);

        self::assertStringContainsString('Nothing to change.', $this->sync());
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));

        $this->getConnectionPool()->getConnectionForTable('sys_registry')->update(
            'sys_registry',
            ['entry_value' => serialize(time() - 1)],
            ['entry_namespace' => PageProtectionRegistry::EDITED]
        );
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));
        self::assertStringContainsString('Storage folder 20 has no', $this->sync());
        self::assertSame(1, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function restrictedContentEnabledWhileTheSyncIsWritingKeepsWordsOut(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->addPageRow(20);
        $replacing = self::PAGES . "\n    replaces: 5";
        $this->createSiteWithFile($replacing);
        $this->sync();
        $this->update(5, ['hidden' => 0, 'index_content_with_restrictions' => 'no']);
        $this->writeFile($replacing . "\nfilters:\n  topic:\n    title: 'Topic'\n    options:\n      news: { title: 'News' }");
        // The filters are written after the plan was made and before the record is hidden.
        $connection = $this->getConnectionPool()->getConnectionForTable(self::TABLE);
        $connection->executeStatement(
            'CREATE TRIGGER probe_edit AFTER INSERT ON tx_kesearch_filters FOR EACH ROW'
            . ' UPDATE ' . self::TABLE . " SET index_content_with_restrictions = 'yes' WHERE uid = 5"
        );
        try {
            $this->sync();
        } finally {
            $connection->executeStatement('DROP TRIGGER probe_edit');
        }

        self::assertSame(1, $this->rows(self::TABLE)[0]['hidden']);
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    /**
     * @param array<string, bool> $input
     */
    #[Test]
    #[DataProvider('failedReleaseProvider')]
    public function changeOfAReplacedProtectedRecordIsNotSettledWhileTheIndexerRuns(array $input): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        $this->edit(5, ['hidden' => 0], ['hidden' => 1]);
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());

        self::assertStringContainsString('the indexer is running', $this->sync($input, 1));
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function dryRunReportsTheChangeOfAReplacedProtectedRecordWithoutSettlingIt(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->addPageRow(20);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        $this->edit(5, ['hidden' => 0], ['hidden' => 1]);

        self::assertStringContainsString('Storage folder 20 has no', $this->sync(['--dry-run' => true]));
        self::assertSame(0, $this->vocabularyRecordsIndexedAt(time() + 60));
    }

    #[Test]
    public function replacedProtectedRecordInUseInAnotherFolderDoesNotEndAProtection(): void
    {
        $this->addRecord(5, ['index_content_with_restrictions' => 'yes']);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        $this->edit(5, ['storagepid' => '30', 'hidden' => 0]);
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());

        $this->writeFile(self::PAGES);
        $this->sync();

        self::assertArrayNotHasKey(30, $this->get(PageProtectionRegistry::class)->findEnded());
    }

    #[Test]
    public function returningDefinitionKeepsItsOwnTrackingRow(): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        $this->writeFile('indexer_configurations: {}');
        $this->sync();
        $this->addRecord(6, ['startingpoints_recursive' => '30']);

        $this->writeFile(self::PAGES . "\n    replaces: 6\n  archive:\n    title: Archive\n    type: page\n    startingpoints_recursive: 30\n    replaces: 5");
        $this->sync();

        self::assertSame(['main.archive', 'main.pages'], array_column($this->configurations(), 'identifier'));
    }

    #[Test]
    public function numericKeyIsImported(): void
    {
        $this->createSiteWithFile(str_replace('  pages:', '  2026:', self::PAGES));
        $this->sync();

        self::assertSame(['main.2026'], array_column($this->configurations(), 'identifier'));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function linkedRecordMovedToAnotherFolderIsLeftAlone(): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();
        $this->update(5, ['storagepid' => '30', 'hidden' => 0]);

        $this->sync();
        self::assertSame(0, $this->rows(self::TABLE)[0]['hidden']);
        self::assertSame(0, $this->rows(ManagedRecordRepository::TRACKING_TABLE)[0]['record_uid']);

        $this->writeFile(self::PAGES . "\n    replaces: 5");
        self::assertStringContainsString('There is no indexer configuration with uid 5', $this->sync(expectedExitCode: 1));
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function claimOrderProvider(): array
    {
        return ['new one first' => [['archive', 'pages']], 'returning one first' => [['pages', 'archive']]];
    }

    /**
     * @param list<string> $keys
     */
    #[Test]
    #[DataProvider('claimOrderProvider')]
    public function recordCannotBeReplacedByTwoDefinitions(array $keys): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        $this->writeFile('indexer_configurations: {}');
        $this->sync();

        $content = "indexer_configurations:\n";
        foreach ($keys as $key) {
            $content .= '  ' . $key . ": { title: T, type: page, startingpoints_recursive: '@root', replaces: 5 }\n";
        }
        $this->writeFile($content);

        self::assertStringContainsString('There is no indexer configuration with uid 5', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function optionWithoutColumnPreventsAutomaticAdoption(): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES . "\n    feed: 'https://example.org/feed'");

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function protectionEnabledWhileTheVocabularyIsBuiltApplies(): void
    {
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'page', 'title' => 'Secretword', 'fe_group' => '']);
        $builder = $this->builderWithProtection(static fn (int $call): array => $call === 0 ? [] : [['type' => 'page', 'storagepid' => '20', 'index_content_with_restrictions' => 'yes']]);

        self::assertSame(0, $builder->build()['words']);
    }

    #[Test]
    public function protectionStartingAndEndingWhileTheVocabularyIsBuiltApplies(): void
    {
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'page', 'title' => 'Secretword', 'fe_group' => '', 'tstamp' => time() - 60]);
        $builder = $this->builderWithProtection(function (int $call): array {
            // As another process does it, past the Registry of this one.
            if ($call === 1) {
                $this->insert('sys_registry', ['entry_namespace' => PageProtectionRegistry::ENDED, 'entry_key' => '20', 'entry_value' => serialize(time())]);
            }

            return [];
        });

        self::assertSame(0, $builder->build()['words']);
    }

    #[Test]
    public function protectionEnabledWhileTheVocabularyIsBuiltKeepsOtherWordsOfTheFolder(): void
    {
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'page', 'title' => 'Secretword', 'fe_group' => '']);
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'news', 'title' => 'Publicword', 'fe_group' => '']);
        $builder = $this->builderWithProtection(static fn (int $call): array => $call === 0 ? [] : [['type' => 'page', 'storagepid' => '20', 'index_content_with_restrictions' => 'yes']]);

        self::assertSame(['records' => 1, 'words' => 1], $builder->build());
    }

    #[Test]
    public function protectionThatKeepsChangingLeavesTheVocabularyAsItIs(): void
    {
        $this->insert('tx_kesearch_index', ['pid' => 20, 'type' => 'page', 'title' => 'Oldword', 'fe_group' => '']);
        $this->get(VocabularyBuilder::class)->build();
        $builder = $this->builderWithProtection(static fn (int $call): array => [['type' => 'page', 'storagepid' => (string)(30 + $call), 'index_content_with_restrictions' => 'yes']]);

        try {
            $builder->build();
            self::fail('The vocabulary was built.');
        } catch (\RuntimeException $exception) {
            self::assertSame(1798440001, $exception->getCode());
        }
        self::assertSame(['oldword'], array_column($this->rows(Vocabulary::TABLE), 'word'));
    }

    #[Test]
    #[DataProvider('endOfProtectionProvider')]
    public function protectionDoesNotEndWhileTheIndexerRuns(string $content): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());

        $this->writeFile($content);
        self::assertStringContainsString('the indexer is running', $this->sync(expectedExitCode: 1));
        self::assertSame(['yes'], array_column($this->configurations(), 'index_content_with_restrictions'));

        $this->get(Registry::class)->remove('tx_kesearch', 'startTimeOfIndexer');
        $this->sync();
        self::assertNotContains('yes', array_column($this->configurations(), 'index_content_with_restrictions'));
    }

    #[Test]
    public function protectionDoesNotEndForARunTheRegistryHasNotSeen(): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        self::assertNull($this->get(Registry::class)->get('tx_kesearch', 'startTimeOfIndexer'));
        $this->insert('sys_registry', ['entry_namespace' => 'tx_kesearch', 'entry_key' => 'startTimeOfIndexer', 'entry_value' => serialize(time())]);

        $this->writeFile(self::PAGES);

        self::assertStringContainsString('the indexer is running', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function newFilterOptionOfAProtectedConfigurationDoesNotEndTheProtection(): void
    {
        $protected = self::PAGES . "\n    index_content_with_restrictions: true";
        $this->createSiteWithFile($protected);
        $this->sync();
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());

        $this->writeFile($protected . "\n    filteroption: news\nfilters:\n  topic:\n    title: 'Topic'\n    options:\n      news: { title: 'News' }");

        self::assertStringContainsString('updated: indexer configuration pages', $this->sync());
        self::assertNull($this->get(Registry::class)->get(PageProtectionRegistry::ENDED, '20'));
    }

    #[Test]
    public function indexerCannotStartWhileTheProtectionEnds(): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        // Records whether the lock is held at the moment the configuration changes.
        $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->executeStatement(
            'CREATE TRIGGER probe_lock AFTER UPDATE ON ' . ManagedRecordRepository::TRACKING_TABLE . ' FOR EACH ROW'
            . " INSERT INTO sys_registry (entry_namespace, entry_key, entry_value) SELECT 'probe', 'locked', COUNT(*)"
            . " FROM sys_registry WHERE entry_namespace = 'tx_kesearch' AND entry_key = 'startTimeOfIndexer'"
        );

        $this->writeFile(self::PAGES);
        try {
            $this->sync();
        } finally {
            $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->executeStatement('DROP TRIGGER probe_lock');
        }

        $entries = array_column($this->rows('sys_registry'), 'entry_value', 'entry_key');
        self::assertSame('1', (string)$entries['locked']);
        self::assertArrayNotHasKey('startTimeOfIndexer', $entries);
    }

    #[Test]
    public function retiredLinkDoesNotTakeTheRecordFromItsOwner(): void
    {
        $archive = "\n  archive: { title: A, type: page, startingpoints_recursive: 30";
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5" . $archive . ' }');
        $this->sync();
        $this->writeFile('indexer_configurations:' . $archive . ', replaces: 5 }');
        $this->sync();
        $this->writeFile('indexer_configurations:' . $archive . ' }');
        $this->sync();

        $this->writeFile(self::PAGES . "\n    replaces: 5" . $archive . ' }');

        self::assertStringContainsString('There is no indexer configuration with uid 5', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function visibleRecordWhoseLinkIsDroppedConflicts(): void
    {
        $this->addRecord(5);
        $this->addRecord(6, ['startingpoints_recursive' => '30']);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5");
        $this->sync();
        $this->update(5, ['hidden' => 0]);

        $this->writeFile(self::PAGES . "\n    replaces: 6");

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function dryRunReportsThatTheIndexerRuns(): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());

        $this->writeFile(self::PAGES);

        self::assertStringContainsString('the indexer is running', $this->sync(['--dry-run' => true], 1));
    }

    #[Test]
    public function indexerLockBlocksOtherRunsAndVanishesWithAKilledSync(): void
    {
        $other = DriverManager::getConnection($GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default']);
        $other->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

        (new IndexerLock($this->getConnectionPool()))->runWhileIdle(function () use ($other): void {
            // Nothing is committed that a killed process could leave behind.
            self::assertSame(0, (int)$other->fetchOne("SELECT COUNT(*) FROM sys_registry WHERE entry_namespace = 'tx_kesearch'"));
            $this->expectException(LockWaitTimeoutException::class);
            $other->insert('sys_registry', ['entry_namespace' => 'tx_kesearch', 'entry_key' => 'startTimeOfIndexer', 'entry_value' => serialize(time())]);
        });
    }

    #[Test]
    public function visibleRecordLinkedToAnotherSiteConflicts(): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();
        $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)
            ->update(ManagedRecordRepository::TRACKING_TABLE, ['site' => 'other'], ['record_uid' => 5]);
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        GeneralUtility::mkdir_deep(Environment::getConfigPath() . '/sites/other/kesearch');
        file_put_contents(Environment::getConfigPath() . '/sites/other/kesearch/search.yaml', 'indexer_configurations: [');
        $this->update(5, ['hidden' => 0]);
        $this->writeFile(str_replace('  pages:', '  renamed:', self::PAGES));

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function omittedTextOptionDoesNotMatchAStoredZero(): void
    {
        $this->addRecord(5, ['content_fields' => '0']);
        $this->createSiteWithFile(str_replace("    content_fields: bodytext\n", '', self::PAGES));

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function protectionCannotEndWhileTheCutoffWouldBeCommittedApart(): void
    {
        $this->createSiteWithFile(self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        $database = $GLOBALS['TYPO3_CONF_VARS']['DB'];
        $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Other'] = $database['Connections']['Default'];
        $GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']['sys_registry'] = 'Other';

        $this->writeFile(self::PAGES);
        try {
            self::assertStringContainsString('sys_registry is mapped to another database connection', $this->sync(expectedExitCode: 1));
        } finally {
            $GLOBALS['TYPO3_CONF_VARS']['DB'] = $database;
        }
    }

    #[Test]
    public function omittedOptionDoesNotMatchAZeroThatDiffersFromTheDefault(): void
    {
        // As an indexer of another extension adds a checkbox that is on by default.
        $GLOBALS['TCA'][self::TABLE]['columns'][RankingField::APPLY_TO_FILES]['config']['default'] = 1;
        $this->addRecord(5, [RankingField::APPLY_TO_FILES => 0]);
        $this->createSiteWithFile(self::PAGES);

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function returningDefinitionDoesNotHideARecordChangedMeanwhile(): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();
        $this->writeFile(self::PAGES . "\n    disabled: true");
        $this->sync();
        $this->update(5, ['hidden' => 0, 'contenttypes' => 'header']);

        $this->writeFile(self::PAGES);

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
        self::assertSame(0, $this->rows(self::TABLE)[0]['hidden']);
    }

    #[Test]
    public function textThatLooksLikeANumberIsComparedAsText(): void
    {
        $this->addRecord(5, ['content_fields' => '1']);
        $this->createSiteWithFile(str_replace('content_fields: bodytext', "content_fields: '1.0'", self::PAGES));

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function numberColumnIsComparedByValue(): void
    {
        $this->addRecord(5, [RankingField::FACTOR => '1.50']);
        $this->createSiteWithFile(self::PAGES . "\n    ranking_factor: 1.5");

        self::assertStringContainsString('adopted: indexer configuration pages (uid 5)', $this->sync());
    }

    /**
     * @param \Closure(int): list<array<string, string>> $configurations by the number of the call
     */
    private function builderWithProtection(\Closure $configurations): VocabularyBuilder
    {
        $provider = new class($configurations) implements IndexerConfigurationProviderInterface {
            private int $calls = 0;

            public function __construct(private readonly \Closure $configurations)
            {
            }

            public function getConfigurations(): array
            {
                return ($this->configurations)($this->calls++);
            }
        };

        return new VocabularyBuilder(
            $this->getConnectionPool(),
            $this->get(Vocabulary::class),
            new PageProtection($this->get(PageProtectionRegistry::class), new IndexerConfigurationService([$provider])),
        );
    }

    #[Test]
    public function recordIsLinkedToOneDefinitionOnly(): void
    {
        $archive = "\n  archive: { title: A, type: page, startingpoints_recursive: 30";
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES . "\n    replaces: 5" . $archive . ' }');
        $this->sync();
        $this->writeFile('indexer_configurations:' . $archive . ', replaces: 5 }');
        $this->sync();

        $this->writeFile(self::PAGES . $archive . ' }');
        $this->sync();

        $links = array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'record_uid', 'identity');
        ksort($links);
        self::assertSame(['archive' => 5, 'pages' => 0], $links);
    }

    #[Test]
    public function recordOfADisabledDefinitionThatIsVisibleAgainConflicts(): void
    {
        $this->addRecord(5);
        $this->createSiteWithFile(self::PAGES);
        $this->sync();
        $this->writeFile(self::PAGES . "\n    disabled: true");
        $this->sync();
        $this->update(5, ['hidden' => 0, 'contenttypes' => 'header']);

        $this->writeFile(self::PAGES . "\n    disabled: true\n  other: { title: O, type: page, startingpoints_recursive: '@root' }");

        self::assertStringContainsString('uid 5 indexes the same', $this->sync(expectedExitCode: 1));
    }

    /**
     * @return iterable<string, array{array<string, bool>}>
     */
    public static function failedReleaseProvider(): iterable
    {
        yield 'sync' => [[]];
        yield 'dry run' => [['--dry-run' => true]];
    }

    /**
     * @param array<string, bool> $input
     */
    #[Test]
    #[DataProvider('failedReleaseProvider')]
    public function recordsOfASiteThatCannotBeReleasedStayTaken(array $input): void
    {
        $filters = "filters:\n  topic:\n    title: 'Topic'\n    options:\n      news: { title: 'News' }\n";
        $this->createSite('before', 1, ['kesearchExtended.storagePid' => 20]);
        GeneralUtility::mkdir_deep(Environment::getConfigPath() . '/sites/before/kesearch');
        file_put_contents(Environment::getConfigPath() . '/sites/before/kesearch/search.yaml', $filters . self::PAGES . "\n    index_content_with_restrictions: true");
        $this->sync();
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/before', true);
        $this->get(CacheManager::class)->flushCaches();
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());
        $this->createSiteWithFile($filters);

        $output = $this->sync($input, 1);

        self::assertStringContainsString('the indexer is running', $output);
        self::assertStringContainsString('filters.topic.options.news: The tag is already used', $output);
        self::assertSame(['before'], array_values(array_unique(array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'site'))));
    }

    /**
     * @param array<string, bool> $input
     */
    #[Test]
    #[DataProvider('failedReleaseProvider')]
    public function indexerRecordOfASiteThatCannotBeReleasedCannotBeReplaced(array $input): void
    {
        $archive = "\n  archive: { title: A, type: page, startingpoints_recursive: 30, replaces: 5 }";
        $this->addRecord(5, ['startingpoints_recursive' => '30']);
        $this->createSite('before', 1, ['kesearchExtended.storagePid' => 20]);
        GeneralUtility::mkdir_deep(Environment::getConfigPath() . '/sites/before/kesearch');
        file_put_contents(Environment::getConfigPath() . '/sites/before/kesearch/search.yaml', self::PAGES . "\n    index_content_with_restrictions: true" . $archive);
        $this->sync();
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/before', true);
        $this->get(CacheManager::class)->flushCaches();
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());
        $this->createSiteWithFile('indexer_configurations:' . $archive);

        $output = $this->sync($input, 1);

        self::assertStringContainsString('the indexer is running', $output);
        self::assertStringContainsString('There is no indexer configuration with uid 5', $output);
        self::assertSame(['before.archive', 'before.pages'], array_column($this->configurations('yaml'), 'identifier'));
    }

    private function createSiteWithFile(string $content): void
    {
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20]);
        $this->writeFile($content);
    }

    private function writeFile(string $content): void
    {
        GeneralUtility::mkdir_deep(dirname($this->filePath()));
        file_put_contents($this->filePath(), $content);
    }

    private function readFile(): string
    {
        return (string)file_get_contents($this->filePath());
    }

    private function filePath(): string
    {
        return Environment::getConfigPath() . '/sites/main/kesearch/search.yaml';
    }

    /**
     * @param array<string, bool> $input
     */
    private function sync(array $input = [], int $expectedExitCode = 0): string
    {
        $command = new CommandTester($this->get(SynchroniseConfigurationCommand::class));
        $exitCode = $command->execute($input);
        self::assertSame($expectedExitCode, $exitCode, $command->getDisplay());

        return $command->getDisplay();
    }

    private function unprotectedSince(): int
    {
        return $this->get(PageProtectionRegistry::class)->findEnded()[20];
    }

    private function addPageRow(int $folder): void
    {
        $this->insert('tx_kesearch_index', ['pid' => $folder, 'type' => 'page', 'title' => 'Secretword', 'fe_group' => '']);
    }

    private function vocabularyRecordsIndexedAt(int $time): int
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->update('tx_kesearch_index', ['tstamp' => $time], ['type' => 'page']);

        return $this->get(VocabularyBuilder::class)->build()['records'];
    }

    /**
     * @param array<string, int|string> ...$edits as an editor does them one after another, an empty one deletes the record
     */
    private function edit(int $uid, array ...$edits): void
    {
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        foreach ($edits as $columns) {
            $dataHandler = $this->get(DataHandler::class);
            $dataHandler->start(
                $columns === [] ? [] : [self::TABLE => [$uid => $columns]],
                $columns === [] ? [self::TABLE => [$uid => ['delete' => 1]]] : [],
                $user
            );
            $dataHandler->process_datamap();
            $dataHandler->process_cmdmap();
            self::assertSame([], $dataHandler->errorLog);
        }
    }

    /**
     * @param array<string, int|string> $columns
     * @param \Closure $beforeWrite after the save marked its folders
     * @param \Closure|null $afterWrite before the save finishes its marks
     */
    private function editWithOverlap(array $columns, \Closure $beforeWrite, ?\Closure $afterWrite = null): void
    {
        $hooks = $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'];
        $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'] = [OverlappingSaveHook::class, ...array_values($hooks), OverlappingSaveHook::class];
        OverlappingSaveHook::$afterWrite = $afterWrite;
        // The first of the two hooks runs before the marks are set.
        OverlappingSaveHook::$beforeWrite = static function () use ($beforeWrite): void {
            OverlappingSaveHook::$beforeWrite = $beforeWrite;
        };
        try {
            $this->edit(5, $columns);
        } finally {
            $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'] = $hooks;
            OverlappingSaveHook::$beforeWrite = null;
            OverlappingSaveHook::$afterWrite = null;
        }
    }

    private function index(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
        GeneralUtility::makeInstance(IndexerRunner::class)->startIndexing(false);
    }

    /**
     * @return list<array<string, mixed>> the file configurations as ke_search gets them, by identifier
     */
    private function configurations(string $source = ''): array
    {
        $configurations = array_values(array_filter(
            $this->get(IndexerConfigurationService::class)->getConfigurations(),
            static fn (array $configuration): bool => $source === '' || $configuration['source'] === $source
        ));
        usort($configurations, static fn (array $a, array $b): int => $a['identifier'] <=> $b['identifier']);

        return $configurations;
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function addRecord(int $uid, array $columns = []): void
    {
        $this->insert(self::TABLE, $columns + [
            'uid' => $uid,
            'pid' => 20,
            'title' => 'Pages',
            'type' => 'page',
            'storagepid' => '20',
            'startingpoints_recursive' => '1',
            'index_page_doctypes' => '1',
            'content_fields' => 'bodytext',
            'contenttypes' => 'text',
        ]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function update(int $uid, array $columns): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::TABLE)->update(self::TABLE, $columns, ['uid' => $uid]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function insert(string $table, array $columns): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->insert($table, $columns);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $table): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder->select('*')->from($table)->orderBy('uid')->executeQuery()->fetchAllAssociative();
    }
}
