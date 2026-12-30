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
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationRepository;

final class ExpectationSyncTest extends FunctionalTestCase
{
    use SiteTrait;

    private const JOBS = "expectations:\n  jobs:\n    phrase: Jobs\n    result: 30\n    user_groups: [1]\n";

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->getConnectionPool()->getConnectionForTable('fe_groups')->insert('fe_groups', ['uid' => 1, 'pid' => 1, 'title' => 'Members']);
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
        $expected = [
            'pid' => 20,
            'sys_language_uid' => -1,
            'phrase' => 'Jobs',
            'record' => 'pages_30',
            'absent' => 0,
            'max_position' => 10,
            'user_groups' => '1',
        ];
        self::assertSame([$expected], $this->visibleExpectations());

        $this->sync(self::JOBS . "    within: 3\n");
        self::assertSame([array_replace($expected, ['max_position' => 3])], $this->visibleExpectations());

        $this->sync("expectations:\n  jobs: { phrase: Jobs, result: '@root', absent: true, languages: [de] }\n");
        self::assertSame(
            [[1, 'pages_1', 1, '']],
            array_map(static fn (array $row): array => [$row['sys_language_uid'], $row['record'], $row['absent'], $row['user_groups']], $this->visibleExpectations()),
        );

        $this->sync("expectations: {}\n");
        self::assertSame([], $this->visibleExpectations());
    }

    #[Test]
    public function recordWithTheSamePhraseResultAndGroupsIsAdopted(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(ExpectationRepository::TABLE);
        $columns = ['pid' => 20, 'sys_language_uid' => -1, 'phrase' => 'jobs', 'record' => 'pages_30', 'max_position' => 5];
        $connection->insert(ExpectationRepository::TABLE, $columns);
        $connection->insert(ExpectationRepository::TABLE, ['user_groups' => '1'] + $columns);

        self::assertStringContainsString('adopted with changes: jobs@-1 (uid 2)', $this->sync(self::JOBS));
        self::assertSame([5, 10], array_column($this->visibleExpectations(), 'max_position'));
    }

    #[Test]
    public function fieldsOfADisabledExpectationAreNotValidated(): void
    {
        $this->sync(self::JOBS);

        self::assertStringContainsString('disabled: jobs@-1', $this->sync("expectations:\n  jobs: { phrase: [], absent: 'no', within: 0, disabled: true }\n"));
        self::assertSame([], $this->visibleExpectations());
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function invalidDefinitionProvider(): \Generator
    {
        yield 'no phrase' => ['{ result: 30 }', 'jobs.phrase: Expected a phrase.'];
        yield 'several phrases' => ['{ phrase: [jobs], result: 30 }', 'jobs.phrase: Expected a phrase.'];
        yield 'no result' => ['{ phrase: jobs }', 'jobs.result: Expected a page uid'];
        yield 'missing record' => ['{ phrase: jobs, result: tt_content_999 }', 'jobs.result: The record tt_content_999 does not exist.'];
        yield 'other table' => ['{ phrase: jobs, result: be_users_1 }', 'jobs.result: Records of "be_users" are not supported'];
        yield 'position 0' => ['{ phrase: jobs, result: 30, within: 0 }', 'jobs.within: Expected a number from 1.'];
        yield 'absent within a position' => ['{ phrase: jobs, result: 30, within: 3, absent: true }', 'jobs.within: A result that has to be absent has no position.'];
        yield 'absent as text' => ['{ phrase: jobs, result: 30, absent: "no" }', 'jobs.absent: Expected true or false.'];
        yield 'group as title' => ['{ phrase: jobs, result: 30, user_groups: [Members] }', 'jobs.user_groups: Expected a list of uids.'];
        yield 'missing group' => ['{ phrase: jobs, result: 30, user_groups: [9] }', 'jobs.user_groups: The user group 9 does not exist.'];
        yield 'unknown field' => ['{ phrase: jobs, result: 30, results: [1] }', 'jobs.results: Unknown field.'];
    }

    #[Test]
    #[DataProvider('invalidDefinitionProvider')]
    public function invalidDefinitionWritesNothing(string $definition, string $expectedError): void
    {
        self::assertStringContainsString($expectedError, $this->sync("expectations:\n  jobs: " . $definition . "\n", 1));
        self::assertSame([], $this->visibleExpectations());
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
    private function visibleExpectations(): array
    {
        return $this->getConnectionPool()->getQueryBuilderForTable(ExpectationRepository::TABLE)
            ->select('pid', 'sys_language_uid', 'phrase', 'record', 'absent', 'max_position', 'user_groups')
            ->from(ExpectationRepository::TABLE)
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
