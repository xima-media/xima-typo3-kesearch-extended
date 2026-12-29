<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;

final class PinnedResultSyncTest extends FunctionalTestCase
{
    use SiteTrait;

    private const JOBS = "pinned_results:\n  jobs:\n    phrases: [Jobs, application]\n    results: ['@root', 30, tt_content_7]\n";

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', ['uid' => 7, 'pid' => 1]);
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20]);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function fileCreatesUpdatesAndHidesItsRecords(): void
    {
        self::assertStringContainsString('created: jobs@-1', $this->sync(self::JOBS));
        self::assertSame([[
            'pid' => 20,
            'sys_language_uid' => -1,
            'phrases' => "Jobs\napplication",
            'records' => 'pages_1,pages_30,tt_content_7',
            'starttime' => 0,
            'endtime' => 0,
            'hidden' => 0,
        ]], $this->pinnedResults());

        $this->sync(self::JOBS . "    languages: [en]\n    starttime: '2026-01-31'\n    endtime: '2035-02-28 18:30'\n");
        $visible = $this->pinnedResults(onlyVisible: true);
        self::assertCount(1, $visible);
        self::assertSame(0, $visible[0]['sys_language_uid']);
        self::assertSame((new \DateTimeImmutable('2026-01-31 00:00'))->getTimestamp(), $visible[0]['starttime']);
        self::assertSame((new \DateTimeImmutable('2035-02-28 18:30'))->getTimestamp(), $visible[0]['endtime']);

        $this->sync("pinned_results: {}\n");
        self::assertSame([], $this->pinnedResults(onlyVisible: true));
    }

    #[Test]
    public function recordWithTheSamePhrasesIsAdopted(): void
    {
        $this->getConnectionPool()->getConnectionForTable(PinnedResultRepository::TABLE)->insert(
            PinnedResultRepository::TABLE,
            ['pid' => 20, 'sys_language_uid' => -1, 'phrases' => "Application\njobs", 'records' => 'pages_30'],
        );

        self::assertStringContainsString('adopted with changes: jobs@-1 (uid 1)', $this->sync(self::JOBS));
        self::assertCount(1, $this->pinnedResults());
        self::assertSame('pages_1,pages_30,tt_content_7', $this->pinnedResults()[0]['records']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidDefinitionProvider(): array
    {
        return [
            'no phrases' => ['{ phrases: [], results: [1] }', 'jobs.phrases: Expected a list of phrases.'],
            'phrases as text' => ['{ phrases: jobs, results: [1] }', 'jobs.phrases: Expected a list of phrases.'],
            'no results' => ['{ phrases: [jobs] }', 'jobs.results: Expected a list of pages and records.'],
            'missing page' => ['{ phrases: [jobs], results: [999] }', 'jobs.results: '],
            'missing record' => ['{ phrases: [jobs], results: [tt_content_999] }', 'jobs.results: The record tt_content_999 does not exist.'],
            'other table' => ['{ phrases: [jobs], results: [be_users_1] }', 'jobs.results: Records of "be_users" are not supported'],
            'date without quotes' => ['{ phrases: [jobs], results: [1], starttime: 2027-01-31 }', 'jobs.starttime: Expected a date in quotes'],
            'impossible date' => ["{ phrases: [jobs], results: [1], endtime: '2027-02-31' }", 'jobs.endtime: Expected a date in quotes'],
            'unknown field' => ['{ phrases: [jobs], results: [1], result: 1 }', 'jobs.result: Unknown field.'],
        ];
    }

    #[Test]
    #[DataProvider('invalidDefinitionProvider')]
    public function invalidDefinitionWritesNothing(string $definition, string $expectedError): void
    {
        self::assertStringContainsString($expectedError, $this->sync("pinned_results:\n  jobs: " . $definition . "\n", 1));
        self::assertSame([], $this->pinnedResults());
    }

    private function sync(string $content, int $expectedExitCode = 0): string
    {
        $directory = Environment::getConfigPath() . '/sites/main/kesearch';
        GeneralUtility::mkdir_deep($directory);
        file_put_contents($directory . '/search.yaml', $content);
        $command = new CommandTester($this->get(SynchroniseConfigurationCommand::class));
        self::assertSame($expectedExitCode, $command->execute([]), $command->getDisplay());

        return $command->getDisplay();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pinnedResults(bool $onlyVisible = false): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable(PinnedResultRepository::TABLE);
        if (!$onlyVisible) {
            $queryBuilder->getRestrictions()->removeAll();
        }

        return $queryBuilder
            ->select('pid', 'sys_language_uid', 'phrases', 'records', 'starttime', 'endtime', 'hidden')
            ->from(PinnedResultRepository::TABLE)
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
