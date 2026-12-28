<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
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
     * All columns of the own tables, and those the TCA overrides add to other tables.
     *
     * @return array<string, list<string>>
     */
    private function columnsOfThisExtension(): array
    {
        $path = ExtensionManagementUtility::extPath('xima_typo3_kesearch_extended') . 'Configuration/TCA/';
        $columns = [];
        foreach (glob($path . '*.php') ?: [] as $file) {
            $table = basename($file, '.php');
            $columns[$table] = array_map(strval(...), array_keys($GLOBALS['TCA'][$table]['columns']));
        }

        // Applied to emptied tables, the overrides leave only what they add themselves,
        // whatever the name. CType has to exist for addRecordType().
        $tca = $GLOBALS['TCA'];
        $GLOBALS['TCA'] = array_map(static fn (array $table): array => [
            'ctrl' => $table['ctrl'],
            'columns' => ['CType' => ['config' => ['items' => []]]],
            'types' => [],
        ], $tca);
        try {
            // A scope per file, as in the core, so an override cannot reach the variables here.
            $load = static function (string $file): void {
                require $file;
            };
            foreach (glob($path . 'Overrides/*.php') ?: [] as $file) {
                $load($file);
            }
            foreach ($GLOBALS['TCA'] as $table => $configuration) {
                $added = array_diff(array_map(strval(...), array_keys($configuration['columns'])), ['CType']);
                // An override that depends on existing columns only shows in the loaded TCA.
                $prefixed = array_filter(
                    array_map(strval(...), array_keys($tca[$table]['columns'])),
                    static fn (string $column): bool => str_starts_with($column, 'tx_ximatypo3kesearchextended_')
                );
                $added = [...$added, ...$prefixed];
                if ($added !== []) {
                    $columns[$table] = array_values(array_unique([...$columns[$table] ?? [], ...$added]));
                }
            }
        } finally {
            $GLOBALS['TCA'] = $tca;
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
