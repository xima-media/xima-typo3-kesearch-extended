<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;

/**
 * The set file of the fixture extension links to the example of the manual.
 */
final class DocumentationExampleTest extends FunctionalTestCase
{
    use SiteTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/configuration_probe',
    ];

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function setAndProjectExamplePassADryRun(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->insert('pages', ['uid' => 42, 'pid' => 1, 'title' => 'Ranked', 'slug' => '/ranked', 'doktype' => 1]);
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20], ['probe/documentation']);
        $directory = Environment::getConfigPath() . '/sites/main/kesearch';
        GeneralUtility::mkdir_deep($directory);
        copy(__DIR__ . '/../../../Documentation/Configuration/AsCode/_Examples/project.yaml', $directory . '/search.yaml');

        $command = new CommandTester($this->get(SynchroniseConfigurationCommand::class));
        $command->execute(['--dry-run' => true]);

        $command->assertCommandIsSuccessful($command->getDisplay());
        self::assertSame(
            [
                'main: would be created: filter content_type@0',
                'main: would be created: filter content_type@1',
                'main: would be created: indexer configuration docs',
                'main: would be created: indexer configuration pages',
                'main: would be created: laptop@0',
                'main: would be created: opening-hours-first@0',
                'main: would be created: opening-hours@0',
                'main: would be created: option events@0',
                'main: would be created: option events@1',
                'main: would be created: option news@0',
                'main: would be created: option news@1',
                'main: would be created: ranking of page 1',
                'main: would be created: ranking of page 42',
            ],
            $this->sortedLines($command->getDisplay()),
        );
    }

    /**
     * @return list<string>
     */
    private function sortedLines(string $output): array
    {
        $lines = array_values(array_filter(explode("\n", trim($output))));
        sort($lines);

        return $lines;
    }
}
