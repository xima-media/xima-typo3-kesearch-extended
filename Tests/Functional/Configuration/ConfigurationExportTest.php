<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\ExportConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFiles;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationRepository;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

final class ConfigurationExportTest extends FunctionalTestCase
{
    use SiteTrait;

    private const INDEXER = 'tx_kesearch_indexerconfig';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/configuration_probe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20]);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function synonymGroupsAreExportedAndAdopted(): void
    {
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->addSynonym(2, "laptop\nnotebook", 1);
        $this->addSynonym(3, "Fahrräder\nbicycle", -1, ['mode' => 'one_way']);
        $this->addSynonym(4, "hidden\ngroup", 0, ['hidden' => 1]);
        $this->addSynonym(5, "other\nfolder", 0, ['pid' => 30]);

        $this->export();

        self::assertSame(['synonyms' => [
            'laptop' => ['terms' => ['laptop', 'notebook'], 'languages' => ['en', 'de']],
            'fahrraeder' => ['terms' => ['Fahrräder', 'bicycle'], 'mode' => 'one_way'],
        ]], $this->exportedFile('synonyms'));
        $this->assertSyncAdopts(SynonymRepository::TABLE, [1, 2, 3]);
    }

    #[Test]
    public function pinnedResultsAreExportedAndAdopted(): void
    {
        $this->insert('tt_content', ['uid' => 7, 'pid' => 1]);
        $columns = ['pid' => 20, 'phrases' => "Opening hours\nopen", 'records' => 'pages_1,tt_content_7'];
        $this->insert(PinnedResultRepository::TABLE, ['uid' => 1, 'sys_language_uid' => 0, 'starttime' => 1800000000] + $columns);
        $this->insert(PinnedResultRepository::TABLE, ['uid' => 2, 'sys_language_uid' => 1, 'starttime' => 1800000000] + $columns);
        $this->insert(PinnedResultRepository::TABLE, ['uid' => 3, 'sys_language_uid' => -1, 'phrases' => 'jobs', 'records' => 'pages_1'] + $columns);
        $this->insert(PinnedResultRepository::TABLE, ['uid' => 4, 'sys_language_uid' => -1, 'phrases' => 'jobs', 'records' => 'pages_30'] + $columns);
        $this->insert(PinnedResultRepository::TABLE, ['uid' => 5, 'hidden' => 1, 'phrases' => 'hidden'] + $columns);
        $this->insert(PinnedResultRepository::TABLE, ['uid' => 6, 'phrases' => 'gone', 'records' => 'pages_999'] + $columns);

        $output = $this->export();

        self::assertStringContainsString('pinned result 6 skipped', $output);
        self::assertStringContainsString('pinned result 3 skipped: Several pinned results have these phrases', $output);
        self::assertSame(['pinned_results' => [
            'opening-hours' => [
                'phrases' => ['Opening hours', 'open'],
                'results' => ['@root', 'tt_content_7'],
                'starttime' => date(\DateTimeInterface::ATOM, 1800000000),
                'languages' => ['en', 'de'],
            ],
        ]], $this->exportedFile('pinned_results'));
        $this->assertSyncAdopts(PinnedResultRepository::TABLE, [1, 2]);
    }

    #[Test]
    public function expectationsAreExportedAndAdopted(): void
    {
        $this->insert('fe_groups', ['uid' => 1, 'pid' => 1, 'title' => 'Members']);
        $columns = ['pid' => 20, 'phrase' => 'Opening hours', 'record' => 'pages_1', 'max_position' => 3];
        $this->insert(ExpectationRepository::TABLE, ['uid' => 1, 'sys_language_uid' => 0] + $columns);
        $this->insert(ExpectationRepository::TABLE, ['uid' => 2, 'sys_language_uid' => 1] + $columns);
        $this->insert(ExpectationRepository::TABLE, ['uid' => 3, 'sys_language_uid' => -1, 'phrase' => 'prices', 'record' => 'pages_30', 'absent' => 1] + $columns);
        $this->insert(ExpectationRepository::TABLE, ['uid' => 4, 'sys_language_uid' => -1, 'phrase' => 'prices', 'record' => 'pages_30', 'user_groups' => '1'] + $columns);
        $this->insert(ExpectationRepository::TABLE, ['uid' => 5, 'hidden' => 1, 'phrase' => 'hidden'] + $columns);
        $this->insert(ExpectationRepository::TABLE, ['uid' => 6, 'record' => 'pages_999'] + $columns);

        $output = $this->export();

        self::assertStringContainsString('expectation 6 skipped: Page 999 does not exist.', $output);
        self::assertSame(['expectations' => [
            'opening-hours' => ['phrase' => 'Opening hours', 'result' => '@root', 'within' => 3, 'languages' => ['en', 'de']],
            'prices' => ['phrase' => 'prices', 'result' => 30, 'absent' => true],
            'prices-2' => ['phrase' => 'prices', 'result' => 30, 'within' => 3, 'user_groups' => [1]],
        ]], $this->exportedFile('expectations'));
        $this->assertSyncAdopts(ExpectationRepository::TABLE, [1, 2, 3, 4]);
    }

    #[Test]
    public function filtersAreExportedAndAdopted(): void
    {
        $this->addOption(1, 'news', 'News', ['sorting' => 2, 'automated_tagging' => '1,30', 'slug' => 'old-news']);
        $this->addOption(2, 'news', 'Neuigkeiten', ['sys_language_uid' => 1, 'l10n_parent' => 1]);
        $this->addOption(3, 'events', 'Events', ['sorting' => 1]);
        $this->addOption(4, 'syscat7', 'Category');
        $this->addOption(5, 'events', 'Termine', ['sys_language_uid' => 1, 'l10n_parent' => 3]);
        $this->addFilter(7, 'Content type', '3,1,4', ['rendertype' => 'checkbox']);
        $this->addFilter(8, 'Inhaltstyp', '3,1,4', ['sys_language_uid' => 1, 'l10n_parent' => 7, 'rendertype' => 'checkbox']);
        $this->addFilter(9, 'Hidden', '', ['hidden' => 1]);

        $output = $this->export();

        self::assertStringNotContainsString('replaces', $output);
        self::assertSame(['filters' => ['content-type' => [
            'title' => 'Content type',
            'rendertype' => 'checkbox',
            'shownumberofresults' => false,
            'alphabeticalsorting' => false,
            'amount' => 0,
            'translations' => ['de' => ['title' => 'Inhaltstyp']],
            'options' => [
                'events' => ['title' => 'Events', 'translations' => ['de' => ['title' => 'Termine']]],
                'news' => [
                    'title' => 'News',
                    'automated_tagging' => ['@root', 30],
                    'translations' => ['de' => ['title' => 'Neuigkeiten']],
                ],
            ],
        ]]], $this->exportedFile('filters'));
        $this->assertSyncAdopts(FilterRecords::TABLE, [7, 8]);
        self::assertSame(['old-news'], array_values(array_filter(array_column($this->rows(FilterRecords::OPTION_TABLE), 'slug'))));
        self::assertCount(5, $this->rows(FilterRecords::OPTION_TABLE));
    }

    #[Test]
    public function filterWithAHiddenOptionIsNamedWithReplaces(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'events', 'Events', ['hidden' => 1]);
        $this->addFilter(7, 'Topic', '1,2');

        $output = $this->export();

        self::assertStringContainsString('filter 7 is named with "replaces"', $output);
        self::assertSame(7, $this->exportedFile('filters')['filters']['topic']['replaces']);
        $this->assertSyncAdopts(FilterRecords::TABLE, [7]);
    }

    #[Test]
    public function recordsAFileCannotExpressAreSkipped(): void
    {
        $this->addOption(1, 'not valid', 'Broken');
        $this->addFilter(7, 'Topic', '1');
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->addSynonym(2, "Notebook\nLaptop", 0);
        $this->addRecord(5, ['filteroption' => 1]);

        $output = $this->export();

        self::assertStringContainsString('option 1 (not valid) skipped: its tag is not valid.', $output);
        self::assertStringContainsString('synonym group 1 skipped: Several groups have these terms', $output);
        self::assertStringContainsString('indexer configuration 5 skipped: no file defines its filter option 1', $output);
        self::assertFileDoesNotExist($this->path('synonyms'));
        self::assertFileDoesNotExist($this->path('indexer_configurations'));
        $this->assertSyncAdopts(FilterRecords::TABLE, [7]);
    }

    #[Test]
    public function indexerConfigurationsAreExportedAndAdopted(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addFilter(7, 'Topic', '1');
        $this->addRecord(5, [
            'filteroption' => 1,
            'content_fields' => '',
            RankingField::FACTOR => '1.50',
            RankingField::APPLY_TO_FILES => 1,
        ]);
        $this->addRecord(6, ['title' => 'Files', 'type' => 'file', 'startingpoints_recursive' => '', 'directories' => "a/\r\nb/", 'fal_storage' => 0]);
        $this->addRecord(9, ['title' => 'Hidden', 'hidden' => 1]);

        $this->export();

        $configurations = $this->exportedFile('indexer_configurations')['indexer_configurations'];
        self::assertSame(['pages', 'files'], array_keys($configurations));
        self::assertSame(['@root'], $configurations['pages']['startingpoints_recursive']);
        self::assertSame('news', $configurations['pages']['filteroption']);
        self::assertSame('', $configurations['pages']['content_fields']);
        self::assertSame(1.5, $configurations['pages']['ranking_factor']);
        self::assertTrue($configurations['pages']['ranking_files']);
        self::assertSame(['a/', 'b/'], $configurations['files']['directories']);
        $this->assertSyncAdopts(self::INDEXER, [5, 6]);
        self::assertSame([1, 1, 1], array_column($this->rows(self::INDEXER), 'hidden'));
    }

    #[Test]
    public function identicalIndexerConfigurationsAreNamedWithReplaces(): void
    {
        $this->addRecord(5);
        $this->addRecord(6, ['title' => 'Pages']);

        $this->export();

        $configurations = $this->exportedFile('indexer_configurations')['indexer_configurations'];
        self::assertSame([5, 6], array_column($configurations, 'replaces'));
        self::assertSame(['pages', 'pages-2'], array_keys($configurations));
        $this->assertSyncAdopts(self::INDEXER, [5, 6]);
    }

    #[Test]
    public function pageRankingsAreExportedAndAdopted(): void
    {
        $this->setRanking(1, '1.00');
        $this->setRanking(20, '2.00');
        $this->setRanking(30, '0.50');

        $this->export();

        self::assertSame(
            ['ranking' => ['pages' => ['@root' => 1.0, '@storage' => 2.0, 30 => 0.5]]],
            $this->exportedFile('ranking')
        );
        $output = $this->sync();
        self::assertStringContainsString('adopted: ranking of page 30', $output);
        self::assertStringNotContainsString('created', $output);
        self::assertSame([1, 20, 30], array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'record_uid'));
    }

    #[Test]
    public function recordsCreatedInTheBackendRoundTrip(): void
    {
        $this->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
        $indexers = [];
        foreach (['page', 'tt_content', 'file', 'news', 'tt_address'] as $type) {
            $indexers['NEW_' . $type] = ['pid' => 20, 'title' => $type, 'type' => $type, 'storagepid' => '20'];
        }
        $indexers['NEW_file']['directories'] = 'fileadmin/';
        $indexers['NEW_news']['targetpid'] = '1';
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            self::INDEXER => $indexers,
            FilterRecords::TABLE => ['NEW_filter' => ['pid' => 20, 'title' => 'Topic', 'options' => 'NEW_option']],
            FilterRecords::OPTION_TABLE => ['NEW_option' => ['pid' => 20, 'title' => 'News', 'tag' => 'news']],
        ], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $output = $this->export();

        self::assertStringNotContainsString('skipped', $output);
        self::assertStringNotContainsString('replaces', $output);
        $this->assertSyncAdopts(self::INDEXER, array_column($this->rows(self::INDEXER), 'uid'));
    }

    #[Test]
    public function existingFilesAreOnlyOverwrittenWithForce(): void
    {
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->export();
        $exported = (string)file_get_contents($this->path('synonyms'));
        $this->addOption(1, 'news', 'News');
        $this->addFilter(7, 'Topic', '1');

        $output = $this->export(expectedExitCode: Command::FAILURE);

        self::assertStringContainsString('synonyms.yaml exists, use --force to overwrite it.', $output);
        self::assertFileDoesNotExist($this->path('filters'));

        $this->export(['--force' => true]);
        self::assertSame($exported, file_get_contents($this->path('synonyms')));
        $filters = (string)file_get_contents($this->path('filters'));
        $this->export(['--force' => true]);
        self::assertSame($exported, file_get_contents($this->path('synonyms')));
        self::assertSame($filters, file_get_contents($this->path('filters')));
    }

    #[Test]
    public function fileWithImportedRecordsIsKeptAlsoWithForce(): void
    {
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->export();
        $exported = (string)file_get_contents($this->path('synonyms'));
        $this->sync();

        self::assertStringContainsString('Nothing to export.', $this->export(['--force' => true]));
        $this->addSynonym(2, "bike\nbicycle", 0);
        $output = $this->export(['--force' => true], Command::FAILURE);

        self::assertStringContainsString('holds imported records', $output);
        self::assertSame($exported, file_get_contents($this->path('synonyms')));
    }

    #[Test]
    public function typeOptionExportsOnlyThatType(): void
    {
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->setRanking(30, '2.00');

        $this->export(['--type' => 'ranking']);

        self::assertFileExists($this->path('ranking'));
        self::assertFileDoesNotExist($this->path('synonyms'));
    }

    #[Test]
    public function nothingIsWrittenIfTheSynchronisationWouldFail(): void
    {
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->writeFile('search', "synonyms:\n  broken: { terms: [one] }\n");

        $output = $this->export(expectedExitCode: Command::FAILURE);

        self::assertStringContainsString('at least two different terms', $output);
        self::assertFileDoesNotExist($this->path('synonyms'));
    }

    #[Test]
    public function recordNamedByAnotherFileIsNotExportedASecondTime(): void
    {
        $this->addRecord(5);
        $this->writeFile('search', "indexer_configurations:\n  own: { title: Own, type: page, startingpoints_recursive: 30, replaces: 5 }\n");

        $output = $this->export(expectedExitCode: Command::FAILURE);

        self::assertStringContainsString('would not take over the record 5', $output);
        self::assertFileDoesNotExist($this->path('indexer_configurations'));
    }

    #[Test]
    public function conflictTheExportWouldCauseForAnotherSiteWritesNothing(): void
    {
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile('search', "ranking:\n  pages:\n    20: 3.0\n", 'other');
        $this->setRanking(20, '2.00');

        $output = $this->export(expectedExitCode: Command::FAILURE);

        self::assertStringContainsString('already sets the factor of this page', $output);
        self::assertFileDoesNotExist($this->path('ranking'));
    }

    #[Test]
    public function errorAnotherSiteAlreadyHasDoesNotStopTheExport(): void
    {
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile('search', "synonyms:\n  broken: { terms: [one] }\n", 'other');
        $this->addSynonym(1, "laptop\nnotebook", 0);

        $this->export();

        self::assertFileExists($this->path('synonyms'));
    }

    #[Test]
    public function recordsOfARemovedFileThatAreVisibleAgainAreExportedAgain(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addFilter(7, 'Topic', '1');
        $this->addRecord(5);
        $this->export();
        $this->sync();
        unlink($this->path('filters'));
        unlink($this->path('indexer_configurations'));
        $this->sync();
        foreach ([FilterRecords::TABLE => 7, FilterRecords::OPTION_TABLE => 1, self::INDEXER => 5] as $table => $uid) {
            $this->getConnectionPool()->getConnectionForTable($table)->update($table, ['hidden' => 0], ['uid' => $uid]);
        }

        $this->export();

        $output = $this->sync();
        self::assertStringNotContainsString('created', $output);
        self::assertStringContainsString('adopted', $output);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function translationThatCannotBeWrittenIsReported(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'news', 'Nouvelles', ['sys_language_uid' => 5, 'l10n_parent' => 1]);
        $this->addFilter(7, 'Topic', '1');
        $this->addFilter(8, '', '1', ['sys_language_uid' => 1, 'l10n_parent' => 7]);

        $output = $this->export();

        self::assertSame(1, substr_count($output, 'translation 2 skipped: the site has no code for its language 5.'));
        self::assertSame(1, substr_count($output, 'translation 8 skipped: it has no title.'));
    }

    #[Test]
    public function filterWithAHiddenSecondTranslationIsSkipped(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addFilter(7, 'Topic', '1');
        $this->addFilter(8, 'Thema', '1', ['sys_language_uid' => 1, 'l10n_parent' => 7]);
        $this->addFilter(9, 'Altes Thema', '1', ['sys_language_uid' => 1, 'l10n_parent' => 7, 'hidden' => 1]);

        $output = $this->export();

        self::assertStringContainsString('filter 7 skipped: keep one translation per language, hidden ones included.', $output);
        self::assertFileDoesNotExist($this->path('filters'));
    }

    #[Test]
    public function filterWhoseOptionOrderWouldChangeIsSkipped(): void
    {
        $this->addOption(1, 'events', 'Events');
        $this->addOption(2, 'syscat7', 'Category');
        $this->addOption(3, 'news', 'News');
        $this->addFilter(7, 'Ordered', '1,2,3');

        $output = $this->export();

        self::assertStringContainsString('filter 7 skipped: its options would change their order', $output);
        self::assertFileDoesNotExist($this->path('filters'));
    }

    #[Test]
    public function overwrittenFileIsRestoredIfTheExportFails(): void
    {
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->writeFile('synonyms', "# own\n");
        $this->writeFile('search', "synonyms:\n  broken: { terms: [one] }\n");

        $this->export(['--force' => true], Command::FAILURE);

        self::assertSame("# own\n", file_get_contents($this->path('synonyms')));
        self::assertSame([], glob($this->path('synonyms') . '.*'));
    }

    #[Test]
    public function rankingAFileAlreadySetsIsNotExported(): void
    {
        $this->writeFile('search', "ranking:\n  pages:\n    30: 3.0\n");
        $this->setRanking(30, '2.00');

        $output = $this->export();

        self::assertStringContainsString('ranking of page 30 skipped: a file already sets its factor.', $output);
        self::assertFileDoesNotExist($this->path('ranking'));
    }

    #[Test]
    public function rankingASiteSetDefinesIsNotOverridden(): void
    {
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20], ['probe/ranking']);
        $this->insert('pages', ['uid' => 40, 'pid' => 1, 'title' => 'Ranked', 'slug' => '/ranked']);
        $this->setRanking(1, '2.00');

        $output = $this->export();

        self::assertStringContainsString('ranking of page 1 skipped: a file already sets its factor.', $output);
        self::assertFileDoesNotExist($this->path('ranking'));
    }

    #[Test]
    public function filesOfAConfigDirectoryOutsideTheProjectAreRead(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('main');
        $paths = [Environment::getProjectPath(), Environment::getPublicPath(), Environment::getVarPath(), Environment::getConfigPath()];
        $outside = dirname($paths[0]) . '/' . basename($paths[0]) . '-config';
        $file = $outside . '/sites/main/kesearch/search.yaml';
        GeneralUtility::mkdir_deep(dirname($file));
        file_put_contents($file, "synonyms: {}\n");

        try {
            $this->initializeEnvironment($paths[0], $paths[1], $paths[2], $outside);
            $files = $this->get(ConfigurationFiles::class)->findForSite($site);
        } finally {
            $this->initializeEnvironment(...$paths);
            GeneralUtility::rmdir($outside, true);
        }

        self::assertSame([$file], array_column($files, 'path'));
    }

    #[Test]
    public function fileOutsideTheProjectIsNotOverwritten(): void
    {
        $paths = [Environment::getProjectPath(), Environment::getPublicPath(), Environment::getVarPath(), Environment::getConfigPath()];
        $outside = dirname($paths[0]) . '/' . basename($paths[0]) . '-config';
        $file = $outside . '/sites/main/kesearch/synonyms.yaml';
        GeneralUtility::mkdir_deep(dirname($file));
        file_put_contents($file, "synonyms: {}\n");
        // A path shorter than the project path is recorded without a name.
        $this->insert(ManagedRecordRepository::TRACKING_TABLE, [
            'site' => 'main',
            'tablename' => SynonymRepository::TABLE,
            'record_uid' => 2,
            'identity' => 'bike@0',
            'source_file' => '',
        ]);
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->get(SiteFinder::class)->getAllSites();

        try {
            $this->initializeEnvironment($paths[0], $paths[1], $paths[2], $outside);
            $output = $this->export(['--force' => true], Command::FAILURE);
            $content = file_get_contents($file);
        } finally {
            $this->initializeEnvironment(...$paths);
            GeneralUtility::rmdir($outside, true);
        }

        self::assertStringContainsString('exists outside the project and is not overwritten', $output);
        self::assertSame("synonyms: {}\n", $content);
    }

    #[Test]
    public function fileTheExportKeepsStillOverridesASet(): void
    {
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20], ['probe/ranking-broken']);
        $this->writeFile('ranking', "ranking:\n  pages:\n    '@root': 2.0\n");
        $this->addSynonym(1, "laptop\nnotebook", 0);

        $this->export();

        self::assertFileExists($this->path('synonyms'));
    }

    #[Test]
    public function symlinkedFileOutsideTheProjectIsNotOverwritten(): void
    {
        $paths = [Environment::getProjectPath(), Environment::getPublicPath(), Environment::getVarPath(), Environment::getConfigPath()];
        $outside = dirname($paths[0]) . '/' . basename($paths[0]) . '-config';
        $link = $paths[0] . '/linked-config';
        GeneralUtility::mkdir_deep($outside . '/sites/main/kesearch');
        file_put_contents($outside . '/sites/main/kesearch/synonyms.yaml', "synonyms: {}\n");
        symlink($outside, $link);
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->get(SiteFinder::class)->getAllSites();

        try {
            $this->initializeEnvironment($paths[0], $paths[1], $paths[2], $link);
            $output = $this->export(['--force' => true], Command::FAILURE);
        } finally {
            $this->initializeEnvironment(...$paths);
            unlink($link);
            GeneralUtility::rmdir($outside, true);
        }

        self::assertStringContainsString('exists outside the project and is not overwritten', $output);
    }

    #[Test]
    public function filterTagsOfAFileThatStaysAreKnown(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'syscat7', 'Category');
        $this->addFilter(7, 'Topic', '2,1');
        $this->addRecord(5, ['filteroption' => 1]);
        $this->writeFile('filters', "filters:\n  topic:\n    title: Topic\n    replaces: 7\n    options:\n      news: { title: News }\n");

        $this->export(['--force' => true]);

        self::assertSame('news', $this->exportedFile('indexer_configurations')['indexer_configurations']['pages']['filteroption']);
    }

    #[Test]
    public function filterTagsOfAnyFileThatStaysAreKnown(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'syscat7', 'Category');
        $this->addFilter(7, 'Topic', '2,1');
        $this->addRecord(5, ['filteroption' => 1]);
        $this->writeFile('synonyms', "filters:\n  topic:\n    title: Topic\n    replaces: 7\n    options:\n      news: { title: News }\n");

        $this->export(['--force' => true]);

        self::assertSame('news', $this->exportedFile('indexer_configurations')['indexer_configurations']['pages']['filteroption']);
        $this->assertSyncAdopts(self::INDEXER, [5]);
    }

    #[Test]
    public function keysOfAFileThatStaysAreTaken(): void
    {
        $this->addRecord(5);
        $this->writeFile('synonyms', "indexer_configurations:\n  pages:\n    title: Other\n    type: page\n    startingpoints_recursive: [30]\n");

        $this->export(['--force' => true]);

        self::assertSame(['pages-2'], array_keys($this->exportedFile('indexer_configurations')['indexer_configurations']));
    }

    #[Test]
    public function pageFactorsOfAFileThatStaysAreKept(): void
    {
        $this->setRanking(1, '2.00');
        $this->setRanking(30, '3.00');
        $this->writeFile('synonyms', "ranking:\n  pages:\n    '@root': 4\n");

        $output = $this->export(['--force' => true]);

        self::assertStringContainsString('ranking of page 1 skipped: a file already sets its factor.', $output);
        self::assertSame([30 => 3.0], $this->exportedFile('ranking')['ranking']['pages']);
    }

    /**
     * @return iterable<string, array{string, string, string}> type, imported content, content at the export
     */
    public static function importedDefinitions(): iterable
    {
        $synonyms = "synonyms:\n  tv:\n    terms: [tv, television]\n";
        $filter = "filters:\n  old:\n    title: Old\n    options:\n      older: { title: Older }\n";
        $indexer = "indexer_configurations:\n  old:\n    title: Old\n    type: page\n    startingpoints_recursive: [30]\n";
        $ranking = "ranking:\n  pages:\n    30: 3\n";
        yield 'synonym group' => ['synonyms', $synonyms, $synonyms];
        $expectation = "expectations:\n  old:\n    phrase: old\n    result: 30\n";
        yield 'expectation' => ['expectations', $expectation, $expectation];
        yield 'renamed synonym group' => ['synonyms', $synonyms, str_replace('  tv:', '  television:', $synonyms)];
        yield 'filter' => ['filters', $filter, $filter];
        yield 'option of a renamed filter' => ['filters', $filter, str_replace('  old:', '  renamed:', $filter)];
        yield 'indexer configuration' => ['indexer_configurations', $indexer, $indexer];
        yield 'page ranking' => ['ranking', $ranking, $ranking];
    }

    #[Test]
    #[DataProvider('importedDefinitions')]
    public function importedFileReachedThroughALinkedDirectoryIsKept(string $type, string $imported, string $content): void
    {
        $this->writeFile($type, $imported);
        $this->sync();
        $this->writeFile($type, $content);
        $this->addBackendRecords();
        $link = Environment::getProjectPath() . '/config-link';
        symlink(Environment::getConfigPath(), $link);

        try {
            $output = $this->exportWithConfigPath($link, Command::FAILURE, $type);
        } finally {
            unlink($link);
        }

        self::assertStringContainsString($type . '.yaml holds imported records or cannot be read', $output);
        self::assertStringEqualsFile($this->path($type), $content);
    }
    #[Test]
    public function importedFileIsKeptAfterTheLinkedDirectoryItWasImportedFromIsGone(): void
    {
        $content = "synonyms:\n  tv:\n    terms: [tv, television]\n";
        $this->writeFile('synonyms', $content);
        $paths = [Environment::getProjectPath(), Environment::getPublicPath(), Environment::getVarPath()];
        $configPath = Environment::getConfigPath();
        $link = Environment::getProjectPath() . '/config-link';
        symlink($configPath, $link);
        $this->get(SiteFinder::class)->getAllSites();
        try {
            $this->initializeEnvironment(...[...$paths, $link]);
            $this->sync();
        } finally {
            $this->initializeEnvironment(...[...$paths, $configPath]);
            unlink($link);
        }
        $content = str_replace('  tv:', '  television:', $content);
        $this->writeFile('synonyms', $content);
        $this->addBackendRecords();

        $output = $this->export(['--force' => true, '--type' => 'synonyms'], Command::FAILURE);

        self::assertStringContainsString('synonyms.yaml holds imported records or cannot be read', $output);
        self::assertStringEqualsFile($this->path('synonyms'), $content);
    }

    #[Test]
    public function fileInADirectoryOutsideTheProjectIsKeptAlsoIfItLinksBackIntoIt(): void
    {
        $content = "synonyms:\n  tv:\n    terms: [tv, television]\n";
        $this->writeFile('synonyms', $content);
        $this->sync();
        $this->addBackendRecords();
        $outside = sys_get_temp_dir() . '/kesearch-extended-' . bin2hex(random_bytes(4));
        mkdir($outside . '/sites/main/kesearch', 0777, true);
        symlink($this->path('synonyms'), $outside . '/sites/main/kesearch/synonyms.yaml');
        $link = Environment::getProjectPath() . '/config-link';
        symlink($outside, $link);

        try {
            $output = $this->exportWithConfigPath($link, Command::FAILURE, 'synonyms');
            self::assertTrue(is_link($outside . '/sites/main/kesearch/synonyms.yaml'));
        } finally {
            unlink($link);
            GeneralUtility::rmdir($outside, true);
        }

        self::assertStringContainsString('exists outside the project and is not overwritten', $output);
        self::assertStringEqualsFile($this->path('synonyms'), $content);
    }

    #[Test]
    public function fileWithoutImportedRecordsIsReplacedThroughALinkedDirectory(): void
    {
        $this->writeFile('synonyms', "synonyms: {}\n");
        $this->addBackendRecords();
        $link = Environment::getProjectPath() . '/config-link';
        symlink(Environment::getConfigPath(), $link);

        try {
            $this->exportWithConfigPath($link, Command::SUCCESS, 'synonyms');
        } finally {
            unlink($link);
        }

        self::assertSame(['laptop'], array_keys($this->exportedFile('synonyms')['synonyms']));
    }

    #[Test]
    public function fileThatCannotBeReadIsNotOverwritten(): void
    {
        $this->addBackendRecords();
        $this->writeFile('synonyms', 'synonyms: [');

        $output = $this->export(['--force' => true], Command::FAILURE);

        self::assertStringContainsString('synonyms.yaml holds imported records or cannot be read', $output);
        self::assertStringEqualsFile($this->path('synonyms'), 'synonyms: [');
    }

    #[Test]
    public function filterIsRetriedOnceAFileThatStaysDisablesTheSetFilter(): void
    {
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20], ['probe/filter']);
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'events', 'Events');
        $this->addFilter(7, 'Topic', '1,2', ['alphabeticalsorting' => 0]);
        $this->writeFile('synonyms', "filters:\n  content:\n    disabled: true\n");

        $this->export();

        self::assertSame(['news', 'events'], array_keys($this->exportedFile('filters')['filters']['topic']['options']));
        $this->assertSyncAdopts(FilterRecords::TABLE, [7]);
    }

    #[Test]
    public function filterIsRetriedAlsoWithAnEmptyFilterFile(): void
    {
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20], ['probe/filter']);
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'events', 'Events');
        $this->addFilter(7, 'Topic', '1,2', ['alphabeticalsorting' => 0]);
        $this->writeFile('indexer_configurations', "filters:\n  content:\n    disabled: true\n");
        $this->writeFile('filters', "filters: {}\n");

        $this->export(['--force' => true]);

        self::assertSame(['news', 'events'], array_keys($this->exportedFile('filters')['filters']['topic']['options']));
    }

    #[Test]
    public function filterNamedByAFileThatStaysIsNotExported(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'events', 'Events');
        $this->addFilter(7, 'Topic', '2,1', ['alphabeticalsorting' => 0]);
        $this->addSynonym(1, "laptop\nnotebook", 0);
        $this->writeFile('search', "filters:\n  topic:\n    title: Topic\n    replaces: 7\n    options:\n      news: { title: News }\n");

        $this->export();

        self::assertFileDoesNotExist($this->path('filters'));
        $this->assertSyncAdopts(SynonymRepository::TABLE, [1]);
    }

    #[Test]
    public function fileAnotherSiteImportedIsNotOverwritten(): void
    {
        $this->insert('pages', ['uid' => 60, 'pid' => 0, 'title' => 'Other', 'slug' => '/', 'is_siteroot' => 1]);
        $this->createSite('other', 60, ['kesearchExtended.storagePid' => 30]);
        $content = "synonyms:\n  tv:\n    terms: [tv, television]\n";
        $this->writeFile('synonyms', $content, 'other');
        $this->sync();
        $this->addSynonym(91, "laptop\nnotebook", 0);
        symlink(dirname($this->path('synonyms', 'other')), dirname($this->path('synonyms')));

        try {
            $output = $this->export(['--force' => true, '--type' => 'synonyms'], Command::FAILURE);
        } finally {
            unlink(dirname($this->path('synonyms')));
        }

        self::assertStringContainsString('synonyms.yaml holds imported records or cannot be read', $output);
        self::assertStringEqualsFile($this->path('synonyms', 'other'), $content);
    }

    #[Test]
    public function fileThatStaysIsReadAlsoIfTheTrackingCannotNameIt(): void
    {
        $outside = sys_get_temp_dir() . '/k' . bin2hex(random_bytes(2));
        mkdir($outside . '/sites/main/kesearch', 0777, true);
        copy(Environment::getConfigPath() . '/sites/main/config.yaml', $outside . '/sites/main/config.yaml');
        file_put_contents($outside . '/sites/main/kesearch/search.yaml', "synonyms:\n  laptop:\n    terms: [laptop, ultrabook]\n");
        $this->addSynonym(1, "laptop\nnotebook", 0);

        try {
            $this->exportWithConfigPath($outside, Command::SUCCESS, 'synonyms');
            $exported = (array)Yaml::parseFile($outside . '/sites/main/kesearch/synonyms.yaml');
        } finally {
            GeneralUtility::rmdir($outside, true);
        }

        self::assertSame(['laptop-2'], array_keys($exported['synonyms']));
    }

    /** One record of each type no file owns. */
    private function addBackendRecords(): void
    {
        $this->addSynonym(91, "laptop\nnotebook", 0);
        $this->insert(ExpectationRepository::TABLE, ['uid' => 91, 'pid' => 20, 'phrase' => 'news', 'record' => 'pages_30', 'max_position' => 1]);
        $this->addOption(91, 'news', 'News');
        $this->addFilter(91, 'Topic', '91');
        $this->addRecord(91, ['title' => 'Backend']);
        $this->setRanking(1, '2.00');
    }

    private function exportWithConfigPath(string $configPath, int $expectedExitCode, string $type): string
    {
        $paths = [Environment::getProjectPath(), Environment::getPublicPath(), Environment::getVarPath()];
        $previous = Environment::getConfigPath();
        $this->get(SiteFinder::class)->getAllSites();
        try {
            $this->initializeEnvironment(...[...$paths, $configPath]);

            return $this->export(['--force' => true, '--type' => $type], $expectedExitCode);
        } finally {
            $this->initializeEnvironment(...[...$paths, $previous]);
        }
    }

    private function initializeEnvironment(string $projectPath, string $publicPath, string $varPath, string $configPath): void
    {
        Environment::initialize(
            Environment::getContext(),
            Environment::isCli(),
            Environment::isComposerMode(),
            $projectPath,
            $publicPath,
            $varPath,
            $configPath,
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX'
        );
    }

    #[Test]
    public function recordsReferringToADeletedPageAreSkipped(): void
    {
        $this->insert('pages', ['uid' => 50, 'pid' => 1, 'title' => 'Gone', 'slug' => '/gone', 'deleted' => 1]);
        $this->addOption(1, 'news', 'News', ['automated_tagging' => '1,50']);
        $this->addFilter(7, 'Topic', '1');
        $this->addFilter(8, 'Target', '', ['target_pid' => 50]);

        $output = $this->export();

        self::assertStringContainsString('option 1 (news) skipped: its page 50 does not exist.', $output);
        self::assertStringContainsString('filter 8 skipped: its target page 50 does not exist.', $output);
        $this->sync();
        self::assertSame(['1,50'], array_column($this->rows(FilterRecords::OPTION_TABLE), 'automated_tagging'));
        self::assertSame([0, 50], array_column($this->rows(FilterRecords::TABLE), 'target_pid'));
    }

    /**
     * @param list<int> $uids records the synchronisation has to take over
     */
    private function assertSyncAdopts(string $table, array $uids): void
    {
        $count = count($this->rows($table));

        $output = $this->sync();

        self::assertStringNotContainsString('created', $output);
        self::assertCount($count, $this->rows($table));
        $linked = [];
        foreach ($this->rows(ManagedRecordRepository::TRACKING_TABLE) as $row) {
            if ($row['tablename'] === $table) {
                $linked[] = $row['record_uid'];
            }
        }
        sort($linked);
        self::assertSame($uids, $linked);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    /**
     * @param array<string, string|bool> $input
     */
    private function export(array $input = [], int $expectedExitCode = Command::SUCCESS): string
    {
        $command = new CommandTester($this->get(ExportConfigurationCommand::class));
        $exitCode = $command->execute(['--site' => 'main', ...$input]);
        self::assertSame($expectedExitCode, $exitCode, $command->getDisplay());

        return $command->getDisplay();
    }

    private function sync(): string
    {
        $command = new CommandTester($this->get(SynchroniseConfigurationCommand::class));
        self::assertSame(Command::SUCCESS, $command->execute([]), $command->getDisplay());

        return $command->getDisplay();
    }

    private function writeFile(string $type, string $content, string $site = 'main'): void
    {
        GeneralUtility::mkdir_deep(dirname($this->path($type, $site)));
        file_put_contents($this->path($type, $site), $content);
    }

    private function path(string $type, string $site = 'main'): string
    {
        return Environment::getConfigPath() . '/sites/' . $site . '/kesearch/' . $type . '.yaml';
    }

    /**
     * @return array<mixed>
     */
    private function exportedFile(string $type): array
    {
        return (array)Yaml::parseFile($this->path($type));
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function addSynonym(int $uid, string $terms, int $language, array $columns = []): void
    {
        $this->insert(SynonymRepository::TABLE, $columns + ['uid' => $uid, 'pid' => 20, 'terms' => $terms, 'sys_language_uid' => $language]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function addFilter(int $uid, string $title, string $options, array $columns = []): void
    {
        $this->insert(FilterRecords::TABLE, $columns + ['uid' => $uid, 'pid' => 20, 'title' => $title, 'options' => $options, 'rendertype' => 'select']);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function addOption(int $uid, string $tag, string $title, array $columns = []): void
    {
        $this->insert(FilterRecords::OPTION_TABLE, $columns + ['uid' => $uid, 'pid' => 20, 'title' => $title, 'tag' => $tag]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function addRecord(int $uid, array $columns = []): void
    {
        $this->insert(self::INDEXER, $columns + [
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

    private function setRanking(int $pageId, string $factor): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', [RankingField::FACTOR => $factor], ['uid' => $pageId]);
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
