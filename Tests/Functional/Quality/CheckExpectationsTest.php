<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Quality;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\CheckExpectationsCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;

/**
 * More than half of the index rows contain "notebook", so all of them score 0
 * and an anonymous search lists them by uid: page 3, 4, 8, 10, 11 and 3 again.
 */
final class CheckExpectationsTest extends FunctionalTestCase
{
    use SiteTrait;

    private const INDEX = 'tx_kesearch_index';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/autocomplete.csv');
        $this->createSite('main', 1, []);
        $this->createSite('other', 50, []);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function resultWithinTheExpectedPositionsPasses(): void
    {
        $this->expect(['record' => 'pages_4', 'max_position' => 2]);

        self::assertSame([[2, true]], $this->positions($this->check()));
    }

    #[Test]
    public function resultBehindTheExpectedPositionFailsWithItsPosition(): void
    {
        $this->expect(['record' => 'pages_4', 'max_position' => 1]);

        self::assertSame([[2, false]], $this->positions($this->check(expectedExitCode: Command::FAILURE)));
        $output = $this->execute([], Command::FAILURE);
        self::assertMatchesRegularExpression('/FAILED \| main +\| en-US +\| +\| notebook +\| pages_4 +\| position 1 +\| position 2 +\|/', $output);
        self::assertStringContainsString('1 checked, 1 failed.', $output);
    }

    #[Test]
    public function missingResultFailsAndPassesOnlyIfItHasToBeAbsent(): void
    {
        $this->expect(['record' => 'pages_9']);
        $this->expect(['record' => 'pages_9', 'absent' => 1]);
        $this->expect(['record' => 'pages_4', 'absent' => 1]);

        self::assertSame([[null, false], [null, true], [2, false]], $this->positions($this->check(expectedExitCode: Command::FAILURE)));
    }

    #[Test]
    public function searchesAsAnonymousVisitorUnlessUserGroupsAreSet(): void
    {
        $this->getConnectionPool()->getConnectionForTable('fe_groups')
            ->insert('fe_groups', ['uid' => 2, 'pid' => 1, 'title' => 'Editors', 'subgroup' => '1']);
        $this->expect(['record' => 'pages_5', 'absent' => 1]);
        $this->expect(['record' => 'pages_5', 'user_groups' => '1']);
        $this->expect(['record' => 'pages_5', 'user_groups' => '2']);

        self::assertSame([[null, true], [3, true], [3, true]], $this->positions($this->check()));
    }

    #[Test]
    public function checksTheLanguageOfTheExpectationOrAllOfTheSite(): void
    {
        $this->expect(['record' => 'pages_3', 'sys_language_uid' => 1, 'max_position' => 1]);
        $this->expect(['record' => 'pages_8', 'sys_language_uid' => -1]);

        $report = $this->check();

        self::assertSame(['de-DE', 'en-US', 'de-DE'], array_column($report['expectations'], 'language'));
        self::assertSame([[1, true], [3, true], [2, true]], $this->positions($report));
    }

    #[Test]
    public function everySiteSearchesItsOwnFolder(): void
    {
        $this->expect(['record' => 'pages_4']);
        $this->expect(['pid' => 60, 'record' => 'pages_52', 'max_position' => 1]);
        $this->expect(['pid' => 60, 'record' => 'pages_4', 'absent' => 1]);

        self::assertSame(['main', 'other', 'other'], array_column($this->check()['expectations'], 'site'));
        self::assertSame(['other', 'other'], array_column($this->check(['--site' => 'other'])['expectations'], 'site'));
    }

    #[Test]
    public function expectationOfAFileBelongsToTheSiteOfTheFile(): void
    {
        $this->useStorageFolder(60);
        $this->expect(['pid' => 60, 'record' => 'pages_52', 'max_position' => 1]);
        $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->insert(ManagedRecordRepository::TRACKING_TABLE, [
            'site' => 'folders',
            'tablename' => ExpectationRepository::TABLE,
            'record_uid' => 1,
            'identity' => 'repair@0',
            'source_file' => 'config/sites/folders/kesearch/expectations.yaml',
        ]);

        self::assertSame(['folders'], array_column($this->check(['--site' => 'folders'])['expectations'], 'site'));
        self::assertSame([], $this->check(['--site' => 'other'])['expectations']);
    }

    #[Test]
    public function storageFolderOutsideOfAllSitesBelongsToTheSiteThatUsesIt(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->insert('pages', ['uid' => 70, 'pid' => 0, 'title' => 'Index', 'slug' => '/', 'doktype' => 254]);
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)->update(self::INDEX, ['pid' => 70], ['pid' => 20]);
        $this->useStorageFolder(70);
        $this->expect(['pid' => 70, 'record' => 'pages_4']);

        $report = $this->check();

        self::assertSame(['folders'], array_column($report['expectations'], 'site'));
        self::assertSame([[2, true]], $this->positions($report));
    }

    #[Test]
    public function settingNamesTheSearchedFoldersInsideTheSite(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/main', true);
        $this->createSite('folders', 1, [FeatureSettings::EXPECTATIONS_STARTING_POINTS => '20,60']);
        $this->expect(['pid' => 1, 'record' => 'pages_4']);
        $this->expect(['pid' => 1, 'record' => 'pages_52', 'absent' => 1]);

        self::assertSame([[2, true], [null, true]], $this->positions($this->check()));
    }

    #[Test]
    public function typoScriptOfTheSiteConfiguresKeSearch(): void
    {
        $this->expect(['record' => 'pages_4']);
        file_put_contents(
            Environment::getConfigPath() . '/sites/main/setup.typoscript',
            "ke_search.extconf.override.searchWordLength = 20\n"
        );
        $this->get(CacheManager::class)->flushCaches();

        self::assertSame([[null, false]], $this->positions($this->check(expectedExitCode: Command::FAILURE)));
    }

    #[Test]
    public function typoScriptSeesALoginOnlyWithUserGroups(): void
    {
        file_put_contents(
            Environment::getConfigPath() . '/sites/main/setup.typoscript',
            "[frontend.user.isLoggedIn]\nke_search.extconf.override.searchWordLength = 20\n[global]\n"
        );
        $this->get(CacheManager::class)->flushCaches();
        $this->expect(['record' => 'pages_4']);
        $this->expect(['record' => 'pages_4', 'user_groups' => '1', 'absent' => 1]);

        self::assertSame([[2, true], [null, true]], $this->positions($this->check()));
    }

    #[Test]
    public function resultFarBehindIsStillFound(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $rows = array_map(static fn (int $page): array => [20, 'Notebook copy', 'page', (string)$page], range(1001, 1600));
        $connection->bulkInsert(self::INDEX, $rows, ['pid', 'title', 'type', 'targetpid']);
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->insert('pages', ['uid' => 1600, 'pid' => 1, 'title' => 'Notebook copy', 'slug' => '/copy']);
        $this->expect(['record' => 'pages_1600', 'absent' => 1]);

        self::assertSame([[606, false]], $this->positions($this->check(expectedExitCode: Command::FAILURE)));
    }

    /**
     * @return \Generator<string, array{array<string, int|string>, non-empty-string}>
     */
    public static function uncheckableProvider(): \Generator
    {
        yield 'unknown language' => [['sys_language_uid' => 7], 'The site has no language 7.'];
        yield 'unknown user group' => [['user_groups' => '1,9'], 'The user groups 9 do not exist or are disabled.'];
        yield 'missing page' => [['record' => 'pages_999'], 'The result pages_999 does not exist.'];
        yield 'record of an extension that is not installed' => [['record' => 'tx_news_domain_model_news_1'], 'The result tx_news_domain_model_news_1 does not exist.'];
        yield 'no result' => [['record' => ''], 'does not exist.'];
        yield 'outside of a site' => [['pid' => 0], 'belongs to no site.'];
    }

    /**
     * @param array<string, int|string> $columns
     * @param non-empty-string $expectedError
     */
    #[Test]
    #[DataProvider('uncheckableProvider')]
    public function expectationThatCannotBeCheckedFails(array $columns, string $expectedError): void
    {
        $this->expect($columns + ['record' => 'pages_4', 'absent' => 1]);

        self::assertStringEndsWith($expectedError, $this->check(expectedExitCode: Command::FAILURE)['expectations'][0]['error']);
        self::assertStringContainsString($expectedError, $this->execute([], Command::FAILURE));
    }

    #[Test]
    public function leavesStatisticsAndContextAlone(): void
    {
        $this->expect(['record' => 'pages_3', 'sys_language_uid' => 1, 'user_groups' => '1']);
        $before = [$this->countRows('tx_kesearch_stat_search'), $this->countRows('tx_kesearch_stat_word')];

        $this->check();

        self::assertSame($before, [$this->countRows('tx_kesearch_stat_search'), $this->countRows('tx_kesearch_stat_word')]);
        self::assertSame(0, $this->get(Context::class)->getPropertyFromAspect('language', 'id'));
        self::assertNotContains(1, $this->get(Context::class)->getPropertyFromAspect('frontend.user', 'groupIds'));
        self::assertArrayNotHasKey('TYPO3_REQUEST', $GLOBALS);
    }

    #[Test]
    public function jsonReportHasTheExpectedAndActualPosition(): void
    {
        $this->expect(['phrase' => 'Ratgeber für <Käufer>', 'record' => 'pages_4', 'max_position' => 3, 'user_groups' => '1']);

        self::assertSame([
            'total' => 1,
            'failed' => 1,
            'expectations' => [[
                'uid' => 1,
                'site' => 'main',
                'language' => 'en-US',
                'userGroups' => [1],
                'phrase' => 'Ratgeber für <Käufer>',
                'result' => 'pages_4',
                'absent' => false,
                'within' => 3,
                'position' => null,
                'met' => false,
                'error' => '',
            ]],
        ], $this->check(expectedExitCode: Command::FAILURE));
        self::assertStringContainsString('Ratgeber für <Käufer>', $this->execute([], Command::FAILURE));
    }

    #[Test]
    public function withoutExpectationsNothingFails(): void
    {
        self::assertStringContainsString('There are no search expectations.', $this->execute([], Command::SUCCESS));
        self::assertSame(['total' => 0, 'failed' => 0, 'expectations' => []], $this->check());
    }

    #[Test]
    public function unknownSiteAndFormatAreInvalid(): void
    {
        $this->execute(['--site' => 'nowhere'], Command::INVALID);
        $this->execute(['--format' => 'xml'], Command::INVALID);
    }

    /**
     * Gives page 1 a site of its own name, because site settings are cached.
     */
    private function useStorageFolder(int $pageId): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/main', true);
        $this->createSite('folders', 1, [FeatureSettings::STORAGE_PID => $pageId]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function expect(array $columns): void
    {
        $this->getConnectionPool()->getConnectionForTable(ExpectationRepository::TABLE)
            ->insert(ExpectationRepository::TABLE, $columns + ['pid' => 20, 'phrase' => 'notebook', 'max_position' => 10]);
    }

    /**
     * @param array<string, string> $input
     * @return array{total: int, failed: int, expectations: list<array<string, mixed>>}
     */
    private function check(array $input = [], int $expectedExitCode = Command::SUCCESS): array
    {
        return json_decode($this->execute($input + ['--format' => 'json'], $expectedExitCode), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string> $input
     */
    private function execute(array $input, int $expectedExitCode): string
    {
        $command = new CommandTester($this->get(CheckExpectationsCommand::class));
        self::assertSame($expectedExitCode, $command->execute($input), $command->getDisplay());

        return $command->getDisplay();
    }

    /**
     * @param array{expectations: list<array<string, mixed>>} $report
     * @return list<array{mixed, mixed}> position and whether the expectation is met
     */
    private function positions(array $report): array
    {
        return array_map(static fn (array $result): array => [$result['position'], $result['met']], $report['expectations']);
    }

    private function countRows(string $table): int
    {
        return $this->getConnectionPool()->getConnectionForTable($table)->count('*', $table, []);
    }
}
