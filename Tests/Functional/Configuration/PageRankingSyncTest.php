<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Tpwd\KeSearch\Event\ModifyFieldValuesBeforeStoringEvent;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Hook\RankingHook;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

final class PageRankingSyncTest extends FunctionalTestCase
{
    use SiteTrait;

    private const INDEXER = <<<'YAML'
        indexer_configurations:
          pages:
            title: 'Pages'
            type: page
            startingpoints_recursive: '@root'
            index_page_doctypes: '1'
            content_fields: bodytext
            contenttypes: [text]
        YAML;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/configuration_probe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $this->insert('pages', ['uid' => 40, 'pid' => 1, 'title' => 'Section', 'slug' => '/section', 'doktype' => 1]);
        $this->insert('pages', ['uid' => 41, 'pid' => 40, 'title' => 'Child', 'slug' => '/section/child', 'doktype' => 1]);
        foreach ([1, 40, 41] as $pageId) {
            $this->insert('tt_content', ['pid' => $pageId, 'CType' => 'text', 'header' => 'Notebook', 'bodytext' => 'Notebook']);
        }
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function factorAppliesToTheSubtreeUntilItIsRemoved(): void
    {
        $this->createSiteWithFile($this->ranking('40: 2.0'));

        $output = $this->sync();

        self::assertStringContainsString('created: ranking of page 40', $output);
        self::assertStringContainsString('next full indexing run', $output);
        self::assertStringContainsString('Nothing to change.', $this->sync());
        self::assertSame([1 => 1.0, 40 => 2.0, 41 => 2.0], $this->indexedFactors());

        $this->writeFile($this->ranking('40: 2.5'));
        self::assertStringContainsString('updated: ranking of page 40', $this->sync());
        self::assertSame([1 => 1.0, 40 => 2.5, 41 => 2.5], $this->indexedFactors());

        $this->writeFile(self::INDEXER);
        self::assertStringContainsString('removed: ranking of page 40', $this->sync());
        self::assertStringContainsString('Nothing to change.', $this->sync());
        self::assertSame([1 => 1.0, 40 => 1.0, 41 => 1.0], $this->indexedFactors());
    }

    #[Test]
    public function fileWinsOnItsPageAndANearerPageFieldStillWins(): void
    {
        $this->update('pages', [RankingField::FACTOR => '5.00'], 40);
        $this->update('pages', [RankingField::FACTOR => '6.00'], 41);
        $this->createSiteWithFile($this->ranking("'@root': 1.5", '40: 2'));

        $this->sync();

        self::assertSame([1 => 1.5, 40 => 2.0, 41 => 6.0], $this->indexedFactors());

        $this->writeFile($this->ranking("'@root': 1.5"));
        $this->sync();
        self::assertSame([1 => 1.5, 40 => 5.0, 41 => 6.0], $this->indexedFactors());
    }

    #[Test]
    public function pagesAndTheirVersionsAndTranslationsAreNeverWritten(): void
    {
        $this->insert('pages', ['uid' => 50, 'pid' => 1, 'title' => 'Abschnitt', 'slug' => '/section', 'doktype' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 40]);
        $this->insert('pages', ['uid' => 51, 'pid' => 1, 'title' => 'Draft', 'slug' => '/section', 'doktype' => 1, 't3ver_oid' => 40, 't3ver_wsid' => 1]);
        $this->insert('tt_content', ['pid' => 40, 'CType' => 'text', 'header' => 'Notebook', 'bodytext' => 'Notebook', 'sys_language_uid' => 1]);
        $pages = $this->rows('pages');
        $this->createSiteWithFile($this->ranking('40: 2.0'));

        $this->sync();
        $this->index();

        $translated = array_filter($this->rows('tx_kesearch_index'), static fn (array $row): bool => (int)$row['language'] === 1);
        self::assertSame([2.0], array_values(array_map(static fn (array $row): float => (float)$row[RankingField::FACTOR], $translated)));

        $this->writeFile(self::INDEXER);
        $this->sync();

        self::assertSame($pages, $this->rows('pages'));
    }

    #[Test]
    public function projectFileReplacesAndDisablesTheFactorsOfASet(): void
    {
        // "1" is the page the set names "@root".
        $this->createSiteWithFile($this->ranking('1: 1.5', '40: { disabled: true }'), ['probe/ranking']);

        $this->sync();

        self::assertSame([1 => 1.5, 40 => 1.5, 41 => 1.5], $this->indexedFactors());

        $this->writeFile(self::INDEXER);
        $this->sync();
        self::assertSame([1 => 3.0, 40 => 4.0, 41 => 4.0], $this->indexedFactors());

        $this->writeFile($this->ranking('40: { disabled: true }'));
        self::assertStringContainsString('disabled: ranking of page 40', $this->sync());
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidRankingProvider(): array
    {
        return [
            'below the range' => ["pages:\n    40: 0.05", 'ranking.pages.40: Expected a number from 0.1 to 10.'],
            'above the range' => ["pages:\n    40: 11", 'ranking.pages.40: Expected a number from 0.1 to 10.'],
            'text' => ["pages:\n    40: '2'", 'ranking.pages.40: Expected a number from 0.1 to 10.'],
            'no value' => ["pages:\n    40:", 'ranking.pages.40: Expected a number from 0.1 to 10.'],
            'unknown page' => ["pages:\n    999: 2", 'ranking.pages.999: Page 999 does not exist.'],
            'translation' => ["pages:\n    50: 2", 'ranking.pages.50: Expected a page of the default language in the live workspace.'],
            'no page reference' => ["pages:\n    home: 2", 'ranking.pages.home: Expected a page uid, "@root" or "@storage".'],
            'page twice' => ["pages:\n    '@root': 2\n    1: 3", 'The page is also set in'],
            'unknown key' => ["files:\n    1: 2", 'ranking.files: Unknown key.'],
            'no mapping' => ['pages: [2]', 'ranking.pages: Expected a mapping of pages to factors.'],
        ];
    }

    #[Test]
    #[DataProvider('invalidRankingProvider')]
    public function invalidRankingWritesNothing(string $ranking, string $expectedError): void
    {
        $this->insert('pages', ['uid' => 50, 'pid' => 1, 'title' => 'Abschnitt', 'sys_language_uid' => 1, 'l10n_parent' => 40]);
        $this->createSiteWithFile(self::INDEXER . "\nranking:\n  " . $ranking . "\n");

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString($expectedError, $output);
        self::assertSame([], $this->rows('tx_ximatypo3kesearchextended_managed'));
    }

    #[Test]
    public function onlyOneSiteSetsTheFactorOfAPage(): void
    {
        $this->createSiteWithFile($this->ranking('40: 2.0'));
        $this->sync();
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile("ranking:\n  pages:\n    40: 3.0\n", 'other');

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('ranking.pages.40: The site main already sets the factor of this page.', $output);
        self::assertSame(2.0, $this->indexedFactors()[40]);

        // A site without files releases its pages, also in a dry run.
        unlink($this->filePath('main'));
        self::assertStringContainsString('would be created: ranking of page 40', $this->sync(['--dry-run' => true]));
        $this->sync();
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function brokenValueOfASetCanBeOverridden(): void
    {
        $this->createSiteWithFile($this->ranking('1: 1.5'), ['probe/ranking-broken']);

        $this->sync();

        self::assertSame([1 => 1.5, 40 => 1.5, 41 => 1.5], $this->indexedFactors());
    }

    #[Test]
    public function factorStaysWithASiteThatCannotBeReleased(): void
    {
        $this->createSiteWithFile('');
        $this->writeFile(str_replace("type: page\n", "type: page\n    index_content_with_restrictions: true\n", $this->ranking('40: 2.0')));
        $this->sync();
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile("ranking:\n  pages:\n    40: 3.0\n", 'other');
        unlink($this->filePath('main'));
        // Releasing main ends the protection of its pages, which waits for the indexer.
        $this->get(Registry::class)->set('tx_kesearch', 'startTimeOfIndexer', time());

        foreach ([true, false] as $dryRun) {
            $output = $this->sync(['--dry-run' => $dryRun], 1);

            self::assertStringContainsString('The site main already sets the factor of this page.', $output);
        }
    }

    #[Test]
    public function sameSetPageUnderTwoNamesFailsAlsoWithAProjectEntry(): void
    {
        $this->createSiteWithFile($this->ranking('1: 1.5'), ['probe/ranking', 'probe/ranking-alias']);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The page is also set in', $output);
    }

    #[Test]
    public function dryRunReportsASecondSiteClaimingAPage(): void
    {
        $this->createSiteWithFile($this->ranking('40: 2.0'));
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile("ranking:\n  pages:\n    40: 3.0\n", 'other');

        $output = $this->sync(['--dry-run' => true], 1);

        self::assertSame(1, substr_count($output, 'would be created: ranking of page 40'));
        self::assertStringContainsString('already sets the factor of this page.', $output);
    }

    #[Test]
    public function importDuringARunChangesNoFactorOfThatRun(): void
    {
        $this->createSiteWithFile($this->ranking('40: 2.0'));
        $this->sync();
        self::assertSame(2.0, $this->factorOfPage41());

        $this->startRun();
        $this->writeFile($this->ranking('40: 2.5'));
        $this->sync();
        self::assertSame(2.0, $this->factorOfPage41());

        $this->startRun();
        self::assertSame(2.5, $this->factorOfPage41());
    }

    private function startRun(): void
    {
        $additionalFields = [];
        GeneralUtility::makeInstance(RankingHook::class)->registerAdditionalFields($additionalFields);
    }

    private function factorOfPage41(): float
    {
        $event = new ModifyFieldValuesBeforeStoringEvent(['type' => 'page'], ['type' => 'page', 'targetpid' => 41]);
        $this->get(EventDispatcherInterface::class)->dispatch($event);

        return (float)$event->getFieldValues()[RankingField::FACTOR];
    }

    #[Test]
    public function siteNamedZeroKeepsItsPage(): void
    {
        $this->createSite('0', 1, ['kesearchExtended.storagePid' => 20]);
        $this->writeFile($this->ranking('40: 2.0'), '0');
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile("ranking:\n  pages:\n    40: 3.0\n", 'other');

        $output = $this->sync(['--dry-run' => true], 1);

        self::assertStringContainsString('The site 0 already sets the factor of this page.', $output);
    }

    #[Test]
    public function pageMovesToASiteThatIsSynchronisedFirst(): void
    {
        $this->createSiteWithFile(self::INDEXER);
        $this->createSite('other', 30, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile("ranking:\n  pages:\n    40: 3.0\n", 'other');
        $this->sync();
        $this->writeFile($this->ranking('40: 2.0'));
        $this->writeFile("ranking:\n  pages: {}\n", 'other');

        self::assertStringContainsString('main: would be created: ranking of page 40', $this->sync(['--dry-run' => true]));
        self::assertStringContainsString('main: created: ranking of page 40', $this->sync());
        self::assertSame(2.0, $this->indexedFactors()[40]);
    }

    #[Test]
    public function pagesMoveAlongAChainOfSites(): void
    {
        $this->insert('pages', ['uid' => 60, 'pid' => 1, 'title' => 'Third storage', 'slug' => '/third', 'doktype' => 254]);
        $this->createSiteWithFile(self::INDEXER);
        $this->createSite('next', 30, ['kesearchExtended.storagePid' => 30]);
        $this->createSite('other', 60, ['kesearchExtended.storagePid' => 60]);
        $this->writeFile("ranking:\n  pages:\n    40: 3.0\n", 'next');
        $this->writeFile("ranking:\n  pages:\n    41: 3.0\n", 'other');
        $this->sync();
        $this->writeFile($this->ranking('40: 2.0'));
        $this->writeFile("ranking:\n  pages:\n    41: 2.0\n", 'next');
        $this->writeFile("ranking:\n  pages: {}\n", 'other');

        foreach ([true, false] as $dryRun) {
            $output = $this->sync(['--dry-run' => $dryRun]);

            self::assertStringContainsString('ranking of page 40', $output);
            self::assertStringContainsString('ranking of page 41', $output);
        }
    }

    private function ranking(string ...$entries): string
    {
        return self::INDEXER . "\nranking:\n  pages:\n    " . implode("\n    ", $entries) . "\n";
    }

    /**
     * @param list<string> $sets
     */
    private function createSiteWithFile(string $content, array $sets = []): void
    {
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20], $sets);
        $this->writeFile($content);
    }

    private function writeFile(string $content, string $site = 'main'): void
    {
        GeneralUtility::mkdir_deep(dirname($this->filePath($site)));
        file_put_contents($this->filePath($site), $content);
    }

    private function filePath(string $site): string
    {
        return Environment::getConfigPath() . '/sites/' . $site . '/kesearch/search.yaml';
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

    private function index(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
        GeneralUtility::makeInstance(IndexerRunner::class)->startIndexing(false);
    }

    /**
     * @return array<int, float> factor of the default language index row by page
     */
    private function indexedFactors(): array
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->truncate('tx_kesearch_index');
        // The runner is shared and keeps the additional fields of its last run.
        GeneralUtility::makeInstance(IndexerRunner::class)->additionalFields = [];
        $this->index();
        $factors = [];
        foreach ($this->rows('tx_kesearch_index') as $row) {
            if ((int)$row['language'] === 0) {
                $factors[(int)$row['targetpid']] = (float)$row[RankingField::FACTOR];
            }
        }
        ksort($factors);

        return $factors;
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function insert(string $table, array $columns): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->insert($table, $columns);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function update(string $table, array $columns, int $uid): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $columns, ['uid' => $uid]);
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
