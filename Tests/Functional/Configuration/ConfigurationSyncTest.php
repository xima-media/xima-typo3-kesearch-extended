<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\Event\BootCompletedEvent;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\EventListener\SynchroniseConfigurationOnBoot;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

final class ConfigurationSyncTest extends FunctionalTestCase
{
    use SiteTrait;

    private const LAPTOP = "synonyms:\n  laptop:\n    terms: [laptop, notebook]\n";

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/configuration_probe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function fileCreatesUpdatesAndHidesItsGroup(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);

        self::assertStringContainsString('created: laptop@-1', $this->sync());
        self::assertSame([['pid' => 20, 'sys_language_uid' => -1, 'terms' => "laptop\nnotebook", 'mode' => 'equivalent', 'hidden' => 0, 'deleted' => 0]], $this->synonymGroups());

        $this->writeFile('main', "synonyms:\n  laptop:\n    terms: [laptop, 'portable computer']\n    mode: one_way\n");
        self::assertStringContainsString('updated: laptop@-1', $this->sync());
        self::assertSame("laptop\nportable computer", $this->synonymGroups()[0]['terms']);
        self::assertSame('one_way', $this->synonymGroups()[0]['mode']);

        $this->writeFile('main', "synonyms: {}\n");
        self::assertStringContainsString('hidden, definition removed: laptop@-1', $this->sync());
        self::assertSame(1, $this->synonymGroups()[0]['hidden']);
        self::assertCount(1, $this->synonymGroups());

        $this->writeFile('main', self::LAPTOP);
        $this->sync();
        self::assertSame(0, $this->synonymGroups()[0]['hidden']);
        self::assertCount(1, $this->synonymGroups());
    }

    #[Test]
    public function removedFileHidesItsGroups(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->sync();

        unlink($this->path('main'));
        $this->sync();

        self::assertSame(1, $this->synonymGroups()[0]['hidden']);
    }

    #[Test]
    public function unchangedFileWritesNothing(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->sync();
        $this->update(SynonymRepository::TABLE, ['tstamp' => 1], 1);
        $this->update(ManagedRecordRepository::TRACKING_TABLE, ['tstamp' => 1], 1);

        self::assertStringContainsString('Nothing to change.', $this->sync());
        self::assertSame(1, (int)$this->rows(SynonymRepository::TABLE)[0]['tstamp']);
        self::assertSame(1, (int)$this->rows(ManagedRecordRepository::TRACKING_TABLE)[0]['tstamp']);
    }

    /**
     * @return array<string, array{array<string, int|string>}>
     */
    public static function manualChangeProvider(): array
    {
        return [
            'edited' => [['terms' => "laptop\nsomething else"]],
            'hidden' => [['hidden' => 1]],
            'deleted' => [['deleted' => 1]],
            'moved' => [['pid' => 30]],
        ];
    }

    /**
     * @param array<string, int|string> $change
     */
    #[Test]
    #[DataProvider('manualChangeProvider')]
    public function manualChangeIsRepaired(array $change): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->sync();
        $expected = $this->synonymGroups();
        $this->update(SynonymRepository::TABLE, $change, 1);
        $changed = $this->synonymGroups();

        self::assertStringContainsString('would be repaired: laptop@-1', $this->sync(['--dry-run' => true]));
        self::assertSame($changed, $this->synonymGroups());
        self::assertStringContainsString('repaired: laptop@-1', $this->sync());
        self::assertSame($expected, $this->synonymGroups());
    }

    #[Test]
    public function hardDeletedGroupIsCreatedAgain(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->sync();
        $this->getConnectionPool()->getConnectionForTable(SynonymRepository::TABLE)->delete(SynonymRepository::TABLE, ['uid' => 1]);

        self::assertStringContainsString('repaired: laptop@-1', $this->sync());
        self::assertCount(1, $this->synonymGroups());
    }

    #[Test]
    public function existingGroupWithTheSameTermsIsAdopted(): void
    {
        $this->addGroup("Notebook\nLaptop", -1, hidden: 1);
        $this->addGroup("laptop\nnotebook", 0);
        $this->createSiteWithFile('main', self::LAPTOP);

        self::assertStringContainsString('adopted with changes: laptop@-1 (uid 1)', $this->sync());
        self::assertCount(2, $this->synonymGroups(), 'The group of another language stays untouched.');
        self::assertSame("laptop\nnotebook", $this->synonymGroups()[0]['terms']);
        self::assertSame(0, $this->synonymGroups()[0]['hidden']);
    }

    #[Test]
    public function identicalGroupIsAdoptedWithoutChange(): void
    {
        $this->addGroup("laptop\nnotebook", -1);
        $this->createSiteWithFile('main', self::LAPTOP);

        self::assertStringContainsString('adopted: laptop@-1 (uid 1)', $this->sync());
        self::assertCount(1, $this->synonymGroups());
    }

    #[Test]
    public function renamedKeyKeepsItsRecord(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->sync();

        $this->writeFile('main', str_replace('  laptop:', '  computer:', self::LAPTOP));
        $this->sync();

        self::assertCount(1, $this->synonymGroups());
        self::assertSame(0, $this->synonymGroups()[0]['hidden']);
    }

    #[Test]
    public function twoCandidatesForAdoptionAreAnError(): void
    {
        $this->addGroup("laptop\nnotebook", -1);
        $this->addGroup("notebook\nlaptop", -1);
        $this->createSiteWithFile('main', self::LAPTOP);
        $before = $this->synonymGroups();

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('sites/main/kesearch/search.yaml: synonyms.laptop: Several groups have these terms', $output);
        self::assertStringContainsString('uid 1, 2', $output);
        self::assertSame($before, $this->synonymGroups());
        self::assertSame([], $this->rows(ManagedRecordRepository::TRACKING_TABLE));
    }

    #[Test]
    public function languagesGetOneRowEachAndUnknownOnesAreSkipped(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP . "    languages: [en, de-DE, fr]\n");

        $output = $this->sync();

        self::assertStringContainsString('synonyms.laptop.languages: The site has no language "fr", skipped.', $output);
        self::assertSame([0, 1], array_column($this->synonymGroups(), 'sys_language_uid'));
    }

    #[Test]
    public function projectFileOverridesAndDisablesGroupsOfASet(): void
    {
        $this->createSiteWithFile('main', "synonyms: {}\n", ['probe/first']);
        $this->sync();
        self::assertSame(["laptop\nnotebook", "phone\nmobile"], array_column($this->synonymGroups(), 'terms'));

        $this->writeFile('main', "synonyms:\n  laptop:\n    terms: [laptop, 'portable computer']\n  phone:\n    disabled: true\n");
        $this->sync();

        self::assertSame(["laptop\nportable computer", "phone\nmobile"], array_column($this->synonymGroups(), 'terms'));
        self::assertSame([0, 1], array_column($this->synonymGroups(), 'hidden'));
        self::assertStringContainsString('Nothing to change.', $this->sync());

        $this->update(SynonymRepository::TABLE, ['hidden' => 0], 2);
        $this->sync();
        self::assertSame([0, 1], array_column($this->synonymGroups(), 'hidden'));
    }

    #[Test]
    public function twoSetsWithTheSameKeyFail(): void
    {
        $this->createSiteWithFile('main', "synonyms: {}\n", ['probe/first', 'probe/second']);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('EXT:configuration_probe/Configuration/Sets/Second/kesearch/synonyms.yaml: synonyms.laptop: The key is also defined in EXT:configuration_probe/Configuration/Sets/First/kesearch/synonyms.yaml.', $output);
        self::assertSame([], $this->synonymGroups());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidFileProvider(): array
    {
        return [
            'syntax' => ["synonyms:\n  laptop: [", 'z.yaml: Malformed'],
            'unknown section' => ["synonym:\n  a: {}\n", 'z.yaml: synonym: Unknown section.'],
            'unknown field' => ["synonyms:\n  a:\n    terms: [a, b]\n    pid: 3\n", 'z.yaml: synonyms.a.pid: Unknown field.'],
            'one term' => ["synonyms:\n  a:\n    terms: [a, A]\n", 'z.yaml: synonyms.a.terms: Expected a list'],
            'mode' => ["synonyms:\n  a:\n    terms: [a, b]\n    mode: both\n", 'z.yaml: synonyms.a.mode: Expected'],
            'key' => ["synonyms:\n  'Lap top':\n    terms: [a, b]\n", 'z.yaml: synonyms.Lap top: Keys may only contain'],
            'list instead of keys' => ["synonyms:\n  - terms: [a, b]\n", 'z.yaml: synonyms: Expected a mapping'],
            'key in two files' => [self::LAPTOP, 'z.yaml: synonyms.laptop: The key is also defined in'],
        ];
    }

    #[Test]
    #[DataProvider('invalidFileProvider')]
    public function invalidFileWritesNothingForItsSiteOnly(string $content, string $expectedError): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->writeFile('main', $content, 'z.yaml');
        $this->createSiteWithFile('other', self::LAPTOP, storagePid: 30);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString($expectedError, $output);
        self::assertSame([30], array_column($this->synonymGroups(), 'pid'));
    }

    #[Test]
    public function missingStorageFolderFails(): void
    {
        $this->createSiteWithFile('unset', self::LAPTOP, storagePid: 0);
        $this->createSiteWithFile('missing', self::LAPTOP, storagePid: 999);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('has configuration files but no site setting kesearchExtended.storagePid', $output);
        self::assertStringContainsString('page 999 does not exist', $output);
        self::assertSame([], $this->synonymGroups());
    }

    #[Test]
    public function sitesSharingAStorageFolderFail(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->createSiteWithFile('other', self::LAPTOP);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('main: site main: The sites main, other share the storage folder 20.', $output);
        self::assertStringContainsString('other: site other: The sites main, other share the storage folder 20.', $output);
        self::assertSame([], $this->synonymGroups());
    }

    #[Test]
    public function removedSiteHidesItsGroups(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->sync();

        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/main', true);
        $this->get(CacheManager::class)->flushCaches();
        $this->createSite('another', 1, []);
        $this->sync();

        self::assertSame(1, $this->synonymGroups()[0]['hidden']);
    }

    #[Test]
    public function dryRunOfARenamedSiteAdoptsItsGroups(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $this->sync();

        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/main', true);
        $this->get(CacheManager::class)->flushCaches();
        $this->createSiteWithFile('renamed', self::LAPTOP);
        $output = $this->sync(['--dry-run' => true]);

        self::assertStringContainsString('renamed: would be adopted: laptop@-1 (uid 1)', $output);
        self::assertStringNotContainsString('would be created', $output);
    }

    #[Test]
    public function filesMovedToAnotherSiteTakeTheirGroupsAlong(): void
    {
        $this->createSiteWithFile('second', self::LAPTOP);
        $this->sync();

        unlink($this->path('second'));
        $this->createSiteWithFile('first', self::LAPTOP);

        self::assertStringNotContainsString('created', $this->sync());
        self::assertCount(1, $this->synonymGroups());
        self::assertSame(0, $this->synonymGroups()[0]['hidden']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function syncCommandProvider(): array
    {
        return [
            'name' => [SynchroniseConfigurationCommand::NAME],
            'abbreviation' => ['k:c:s'],
            'abbreviation in capitals' => ['K:C:S'],
            'empty segment' => ['kesearch-extended::sync'],
        ];
    }

    #[Test]
    #[DataProvider('syncCommandProvider')]
    public function bootLeavesTheImportToTheSyncCommand(string $command): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $arguments = $_SERVER['argv'];
        $_SERVER['argv'] = ['typo3', $command, '--dry-run'];
        try {
            $this->get(SynchroniseConfigurationOnBoot::class)(new BootCompletedEvent(false));
        } finally {
            $_SERVER['argv'] = $arguments;
        }

        self::assertSame([], $this->synonymGroups());
    }

    #[Test]
    public function bootImportsChangesOnceAndOnlyLogsErrors(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        $listener = $this->get(SynchroniseConfigurationOnBoot::class);

        $listener(new BootCompletedEvent(false));
        self::assertCount(1, $this->synonymGroups());

        $this->update(SynonymRepository::TABLE, ['hidden' => 1], 1);
        $listener(new BootCompletedEvent(false));
        self::assertSame(1, $this->synonymGroups()[0]['hidden'], 'Without a changed file nothing is synchronised.');

        $this->get(CacheManager::class)->flushCaches();
        $listener(new BootCompletedEvent(false));
        self::assertSame(0, $this->synonymGroups()[0]['hidden']);

        $this->writeFile('main', 'synonyms: [');
        $listener(new BootCompletedEvent(false));
        self::assertSame(0, $this->synonymGroups()[0]['hidden']);
    }

    #[Test]
    public function frontendRequestImportsAndNeverFails(): void
    {
        $this->createSiteWithFile('main', self::LAPTOP);
        file_put_contents(Environment::getConfigPath() . '/sites/main/setup.typoscript', "page = PAGE\npage.10 = TEXT\npage.10.value = Home\n");
        $this->get(CacheManager::class)->flushCaches();

        $response = $this->executeFrontendSubRequest(new InternalRequest('https://main.example.com/'));
        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $this->synonymGroups());

        $this->writeFile('main', 'synonyms: [');
        $response = $this->executeFrontendSubRequest(new InternalRequest('https://main.example.com/'));
        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $this->synonymGroups());
    }

    /**
     * @param list<string> $sets
     */
    private function createSiteWithFile(string $identifier, string $content, array $sets = [], int $storagePid = 20): void
    {
        $this->createSite($identifier, 1, ['kesearchExtended.storagePid' => $storagePid], $sets);
        $this->writeFile($identifier, $content);
    }

    private function path(string $site, string $name = 'search.yaml'): string
    {
        return Environment::getConfigPath() . '/sites/' . $site . '/kesearch/' . $name;
    }

    private function writeFile(string $site, string $content, string $name = 'search.yaml'): void
    {
        GeneralUtility::mkdir_deep(dirname($this->path($site, $name)));
        file_put_contents($this->path($site, $name), $content);
        clearstatcache();
    }

    /**
     * @param array<string, bool> $options
     */
    private function sync(array $options = [], int $expectedExitCode = 0): string
    {
        $tester = new CommandTester($this->get(SynchroniseConfigurationCommand::class));
        $exitCode = $tester->execute($options);
        self::assertSame($expectedExitCode, $exitCode, $tester->getDisplay());

        return $tester->getDisplay();
    }

    private function addGroup(string $terms, int $language, int $hidden = 0): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable(SynonymRepository::TABLE)
            ->insert(SynonymRepository::TABLE, ['pid' => 20, 'terms' => $terms, 'sys_language_uid' => $language, 'hidden' => $hidden, 'mode' => 'equivalent']);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function update(string $table, array $values, int $uid): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $values, ['uid' => $uid]);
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

    /**
     * @return list<array{pid: int, sys_language_uid: int, terms: string, mode: string, hidden: int, deleted: int}>
     */
    private function synonymGroups(): array
    {
        return array_map(static fn (array $row): array => [
            'pid' => (int)$row['pid'],
            'sys_language_uid' => (int)$row['sys_language_uid'],
            'terms' => (string)$row['terms'],
            'mode' => (string)$row['mode'],
            'hidden' => (int)$row['hidden'],
            'deleted' => (int)$row['deleted'],
        ], $this->rows(SynonymRepository::TABLE));
    }
}
