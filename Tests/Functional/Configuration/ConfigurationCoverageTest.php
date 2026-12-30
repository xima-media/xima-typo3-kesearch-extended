<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Configuration\Tca\TcaFactory;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Popular\MostSearchedPagesProcessor;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationRepository;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * Search configuration that only exists in the database cannot be versioned, so
 * every TCA table and column of this extension has to be classified here.
 */
final class ConfigurationCoverageTest extends FunctionalTestCase
{
    private const FILE_MANAGED = [
        'pages' => [RankingField::FACTOR],
        'tx_kesearch_indexerconfig' => [RankingField::FACTOR, RankingField::APPLY_TO_FILES],
        SynonymRepository::TABLE => ['terms', 'mode', 'sys_language_uid', 'hidden'],
        PinnedResultRepository::TABLE => ['phrases', 'records', 'sys_language_uid', 'hidden', 'starttime', 'endtime'],
        ExpectationRepository::TABLE => ['phrase', 'record', 'absent', 'max_position', 'user_groups', 'sys_language_uid', 'hidden'],
    ];

    private const RUNTIME_OR_CONTENT = [
        // Origin of an AI proposal, and a pointer files do not need: a group lists its languages.
        SynonymRepository::TABLE => ['source_phrase', 'without_results', 'ai_model', 'l10n_parent'],
        PinnedResultRepository::TABLE => ['l10n_parent'],
        ExpectationRepository::TABLE => ['l10n_parent'],
        // Content element
        'tt_content' => [MostSearchedPagesProcessor::EDITORIAL_PAGES_FIELD, MostSearchedPagesProcessor::LIMIT_FIELD],
    ];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function everyTcaTableIsClassified(): void
    {
        self::assertSame(
            [ExpectationRepository::TABLE, PinnedResultRepository::TABLE, SynonymRepository::TABLE],
            array_keys(array_diff_key($GLOBALS['TCA'], $this->tcaWithoutThisExtension())),
            'Make a new table manageable by the configuration files, or list it as runtime data or content.'
        );
    }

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
     * The columns of the loaded TCA that are missing without this extension: those
     * of its own tables, and what it adds to other tables.
     *
     * @return array<string, list<string>>
     */
    private function columnsOfThisExtension(): array
    {
        $without = $this->tcaWithoutThisExtension();
        $columns = [];
        foreach ($GLOBALS['TCA'] as $table => $configuration) {
            $added = array_diff_key($configuration['columns'], $without[$table]['columns'] ?? []);
            $columns[$table] = array_map(strval(...), array_keys($added));
        }

        return $columns;
    }

    /**
     * Built without the TCA files of this extension, and without any event
     * listener, so that one of this extension cannot add to both sides.
     *
     * @return array<string, mixed>
     */
    private function tcaWithoutThisExtension(): array
    {
        $packageManager = self::createStub(PackageManager::class);
        $packageManager->method('getActivePackages')->willReturn(array_filter(
            $this->get(PackageManager::class)->getActivePackages(),
            static fn (PackageInterface $package): bool => $package->getPackageKey() !== 'xima_typo3_kesearch_extended'
        ));
        $eventDispatcher = self::createStub(EventDispatcherInterface::class);
        $eventDispatcher->method('dispatch')->willReturnArgument(0);

        // create() unsets $GLOBALS['TCA'].
        $tca = $GLOBALS['TCA'];
        try {
            return (new TcaFactory($packageManager, $eventDispatcher, $this->get('cache.core')))->create();
        } finally {
            $GLOBALS['TCA'] = $tca;
        }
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
