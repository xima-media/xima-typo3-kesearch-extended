<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Indexer\IndexerBase;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtectionRegistry;
use Xima\XimaTypo3KesearchExtended\Suggestion\Vocabulary;
use Xima\XimaTypo3KesearchExtended\Suggestion\VocabularyBuilder;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;

/**
 * The installation has no configuration files, so nothing is ever synchronised.
 */
final class PageProtectionTest extends FunctionalTestCase
{
    use SiteTrait;

    private const CONFIGURATIONS = 'tx_kesearch_indexerconfig';
    private const INDEX = 'tx_kesearch_index';
    private const RESTRICTED = ['index_content_with_restrictions' => 'yes'];
    private const UNRESTRICTED = ['index_content_with_restrictions' => 'no'];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $this->insert('tt_content', ['pid' => 1, 'CType' => 'text', 'bodytext' => 'Notebook']);
        $this->insert('tt_content', ['pid' => 1, 'CType' => 'text', 'bodytext' => 'Secretword', 'fe_group' => '1']);
        $this->insert('pages', ['uid' => 40, 'pid' => 1, 'title' => 'Archive', 'slug' => '/archive', 'doktype' => 1]);
        $this->insert('tt_content', ['pid' => 40, 'CType' => 'text', 'bodytext' => 'Lantern']);
        $this->createSite('main', 1, []);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
        // Page 1 with the restricted element, and page 40 without one.
        $this->addConfiguration(5, ['single_pages' => '1', ...self::RESTRICTED]);
        $this->addConfiguration(6, ['single_pages' => '40']);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    /**
     * @return array<string, array{list<array<string, int|string>>, list<string>}>
     */
    public static function endOfProtectionProvider(): array
    {
        return [
            'option switched off' => [[self::UNRESTRICTED], ['lantern', 'notebook']],
            'other type' => [[['type' => 'tt_content']], ['lantern', 'notebook']],
            'other storage folder' => [[['storagepid' => '30']], ['lantern']],
            'other storage folder, then switched off' => [[['storagepid' => '30'], self::UNRESTRICTED], ['lantern', 'notebook']],
            'hidden, then switched off' => [[['hidden' => 1], self::UNRESTRICTED], ['lantern']],
            'hidden' => [[['hidden' => 1]], ['lantern']],
            'deleted' => [[[]], ['lantern']],
        ];
    }

    /**
     * @param list<array<string, int|string>> $edits
     * @param list<string> $expectedWords
     */
    #[Test]
    #[DataProvider('endOfProtectionProvider')]
    public function wordsStayOutUntilAFullRunAndThenReturn(array $edits, array $expectedWords): void
    {
        $this->index();
        self::assertStringContainsString('Secretword', implode(' ', array_column($this->rows(self::INDEX), 'content')));

        $this->edit(5, ...$edits);
        self::assertSame([], $this->buildVocabulary());

        $this->index(IndexerBase::INDEXING_MODE_INCREMENTAL);
        self::assertSame([], $this->buildVocabulary());

        $this->index();
        self::assertSame($expectedWords, $this->buildVocabulary());
    }

    #[Test]
    public function protectionThatStartsAgainKeepsWordsOutAgain(): void
    {
        $this->index();
        $this->edit(5, self::UNRESTRICTED);
        $this->index();

        $this->edit(5, self::RESTRICTED);
        $this->index();
        self::assertSame([], $this->buildVocabulary());

        $this->edit(5, self::UNRESTRICTED);
        self::assertSame([], $this->buildVocabulary());
        $this->index();
        self::assertSame(['lantern', 'notebook'], $this->buildVocabulary());
    }

    #[Test]
    public function changeDuringARunKeepsWordsOutUntilTheNextOne(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $connection->executeStatement(
            'CREATE TRIGGER probe_edit AFTER INSERT ON ' . self::INDEX . ' FOR EACH ROW'
            . ' UPDATE ' . self::CONFIGURATIONS . " SET index_content_with_restrictions = 'no' WHERE uid = 5"
        );
        try {
            $this->index();
        } finally {
            $connection->executeStatement('DROP TRIGGER probe_edit');
        }
        self::assertSame([], $this->buildVocabulary());

        $this->index();
        self::assertSame(['lantern', 'notebook'], $this->buildVocabulary());
    }

    #[Test]
    public function configurationDeletedWithItsPageKeepsWordsOut(): void
    {
        $this->index();
        $this->edit(5, self::UNRESTRICTED);
        $this->index();
        // Past the hooks for edits, like the restore of a record.
        $this->getConnectionPool()->getConnectionForTable(self::CONFIGURATIONS)->update(self::CONFIGURATIONS, self::RESTRICTED, ['uid' => 5]);
        $this->index();

        $this->command('pages', 20, 'delete');

        self::assertSame(1, $this->rows(self::CONFIGURATIONS)[0]['deleted']);
        self::assertSame([], $this->buildVocabulary());
    }

    #[Test]
    public function rowWrittenInTheSecondTheNextRunStartsStaysOut(): void
    {
        $this->index();
        $this->edit(5, self::UNRESTRICTED);
        // A page that is gone since, so that no run writes its row again.
        $this->insert(self::INDEX, ['pid' => 20, 'type' => 'page', 'title' => 'Vanishedword', 'fe_group' => '', 'orig_uid' => 99]);
        $connection = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $connection->executeStatement(
            'CREATE TRIGGER probe_start AFTER INSERT ON sys_registry FOR EACH ROW'
            . ' UPDATE ' . self::INDEX . " SET tstamp = CAST(SUBSTRING_INDEX(SUBSTRING(NEW.entry_value, 3), ';', 1) AS UNSIGNED)"
            . " WHERE orig_uid = 99 AND NEW.entry_key = 'startTimeOfIndexer'"
        );
        try {
            $this->index();
        } finally {
            $connection->executeStatement('DROP TRIGGER probe_start');
        }

        self::assertContains('Vanishedword', array_column($this->rows(self::INDEX), 'title'));
        self::assertSame(['lantern', 'notebook'], $this->buildVocabulary());
    }

    #[Test]
    public function runThatStartsInTheSecondTheProtectionEndedReturnsTheWords(): void
    {
        $this->edit(5, self::UNRESTRICTED);
        $this->index();
        // The start of a second leaves the run time to write its rows within it.
        time_sleep_until(time() + 1);
        $this->get(PageProtectionRegistry::class)->end([20], time());

        $this->index();

        self::assertSame(['lantern', 'notebook'], $this->buildVocabulary());
    }

    #[Test]
    public function restrictedRowsOfAnIncrementalRunDoNotDelayTheEndInTheSameProcess(): void
    {
        $this->index();
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['tstamp' => time() + 60], ['pid' => 1]);
        $this->index(IndexerBase::INDEXING_MODE_INCREMENTAL);

        $this->edit(5, self::UNRESTRICTED);
        self::assertSame([], $this->buildVocabulary());
        $this->index();
        self::assertSame(['lantern', 'notebook'], $this->buildVocabulary());
    }

    #[Test]
    public function editOfAnUnrestrictedConfigurationKeepsTheWords(): void
    {
        $this->edit(5, self::UNRESTRICTED);
        $this->index();
        $this->index();
        $words = $this->buildVocabulary();
        self::assertSame(['lantern', 'notebook'], $words);

        $this->edit(5, ['title' => 'Renamed'], ['storagepid' => '30'], ['type' => 'tt_content'], ['hidden' => 1], []);

        self::assertSame($words, $this->buildVocabulary());
    }

    #[Test]
    public function installationWithoutRestrictedContentStoresNothing(): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::CONFIGURATIONS)->delete(self::CONFIGURATIONS, ['uid' => 5]);
        $this->edit(6, ['title' => 'Renamed']);
        $this->index();

        $registry = $this->get(PageProtectionRegistry::class);
        self::assertSame([[], []], [$registry->findEdited(), $registry->findEnded()]);
    }

    /**
     * The rows before are aged, so that they differ from those of this run.
     */
    private function index(int $mode = IndexerBase::INDEXING_MODE_FULL): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)->executeStatement('UPDATE ' . self::INDEX . ' SET tstamp = tstamp - 60');
        $runner = $this->get(IndexerRunner::class);
        $runner->additionalFields = [];
        $report = $runner->startIndexing(true, [], '', $mode);
        self::assertSame([], $runner->indexingErrors, $report);
    }

    /**
     * @return list<string> without the page titles
     */
    private function buildVocabulary(): array
    {
        $this->get(VocabularyBuilder::class)->build();
        $words = array_unique(array_column($this->rows(Vocabulary::TABLE), 'word'));
        sort($words);

        return array_values(array_diff($words, ['root', 'archive']));
    }

    /**
     * @param array<string, int|string> ...$edits as an editor does them one after another, an empty one deletes the record
     */
    private function edit(int $uid, array ...$edits): void
    {
        foreach ($edits as $columns) {
            if ($columns === []) {
                $this->command(self::CONFIGURATIONS, $uid, 'delete');
                continue;
            }
            $dataHandler = $this->get(DataHandler::class);
            $dataHandler->start([self::CONFIGURATIONS => [$uid => $columns]], []);
            $dataHandler->process_datamap();
            self::assertSame([], $dataHandler->errorLog);
        }
    }

    private function command(string $table, int $uid, string $command): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], [$table => [$uid => [$command => 1]]]);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function addConfiguration(int $uid, array $columns): void
    {
        $this->insert(self::CONFIGURATIONS, $columns + [
            'uid' => $uid,
            'pid' => 20,
            'title' => 'Pages',
            'type' => 'page',
            'storagepid' => '20',
            'index_page_doctypes' => '1',
            'content_fields' => 'bodytext',
            'contenttypes' => 'text',
        ]);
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
