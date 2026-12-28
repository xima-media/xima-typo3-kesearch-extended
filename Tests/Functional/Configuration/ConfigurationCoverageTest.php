<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Configuration\Tca\TcaFactory;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Popular\MostSearchedPagesProcessor;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * Search configuration that only exists in the database cannot be versioned, so
 * every TCA column of this extension has to be classified here.
 */
final class ConfigurationCoverageTest extends FunctionalTestCase
{
    private const FILE_MANAGED = [
        'pages' => [RankingField::FACTOR],
        'tx_kesearch_indexerconfig' => [RankingField::FACTOR, RankingField::APPLY_TO_FILES],
        SynonymRepository::TABLE => ['terms', 'mode', 'sys_language_uid', 'hidden'],
    ];

    private const RUNTIME_OR_CONTENT = [
        // Origin of an AI proposal, and a pointer files do not need: a group lists its languages.
        SynonymRepository::TABLE => ['source_phrase', 'ai_model', 'l10n_parent'],
        // Content element
        'tt_content' => [MostSearchedPagesProcessor::EDITORIAL_PAGES_FIELD, MostSearchedPagesProcessor::LIMIT_FIELD],
    ];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function everyTcaColumnIsFileManagedOrRuntimeOrContent(): void
    {
        $classified = [
            ...$this->columnNames(self::FILE_MANAGED),
            ...$this->columnNames(self::RUNTIME_OR_CONTENT),
        ];
        $existing = $this->columnNames($this->columnsOfThisExtension());
        sort($classified);
        sort($existing);

        self::assertSame(
            $classified,
            $existing,
            'Make a new column manageable by the configuration files, or list it as runtime data or content.'
        );
    }

    /**
     * The columns of the loaded TCA that are missing in a TCA built without this
     * extension: those of its own tables, and what it adds to other tables.
     *
     * @return array<string, list<string>>
     */
    private function columnsOfThisExtension(): array
    {
        $tca = $GLOBALS['TCA'];
        $packageManager = self::createStub(PackageManager::class);
        $packageManager->method('getActivePackages')->willReturn(array_filter(
            $this->get(PackageManager::class)->getActivePackages(),
            static fn (PackageInterface $package): bool => $package->getPackageKey() !== 'xima_typo3_kesearch_extended'
        ));
        try {
            // create() unsets $GLOBALS['TCA'].
            $without = (new TcaFactory($packageManager, $this->get(EventDispatcherInterface::class), $this->get('cache.core')))->create();
        } finally {
            $GLOBALS['TCA'] = $tca;
        }

        $columns = [];
        foreach ($tca as $table => $configuration) {
            $added = array_diff_key($configuration['columns'], $without[$table]['columns'] ?? []);
            $columns[$table] = array_map(strval(...), array_keys($added));
        }

        return $columns;
    }

    /**
     * @param array<string, list<string>> $columnsByTable
     * @return list<string>
     */
    private function columnNames(array $columnsByTable): array
    {
        $names = [];
        foreach ($columnsByTable as $table => $columns) {
            foreach ($columns as $column) {
                $names[] = $table . '.' . $column;
            }
        }

        return $names;
    }
}
