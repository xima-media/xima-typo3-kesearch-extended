<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFile;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerConfigurationPlanner;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinition;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Writes the columns that differ from what a file without them means.
 *
 * @internal
 */
final readonly class IndexerConfigurationExporter implements RecordExporter
{
    private const SKIPPED_COLUMNS = ['title', 'type', 'storagepid', 'hidden', RankingField::FACTOR, RankingField::APPLY_TO_FILES];

    private const PAGE_LISTS = ['startingpoints_recursive', 'single_pages', 'sysfolder'];

    private const CATEGORIES = 'index_news_category_selection';

    public function __construct(
        private ManagedRecordRepository $repository,
        private IndexerDefinitions $indexerDefinitions,
        private IndexerConfigurationPlanner $planner,
    ) {
    }

    public function export(ExportContext $context): array
    {
        $records = array_filter(
            $this->repository->findIndexerConfigurations(),
            static fn (array $record): bool => !$record['hidden'] && (string)$record['storagepid'] === (string)$context->storagePid
                && !$context->isLinked(IndexerDefinitions::TABLE, (int)$record['uid'])
        );

        $definitions = [];
        foreach ($records as $record) {
            $uid = (int)$record['uid'];
            $values = $this->values($context, $record);
            if ($values === null) {
                continue;
            }
            [$indexer, $error] = $this->build($context, $values);
            if ($indexer === null) {
                $context->skip('indexer configuration ' . $uid, $error);
                continue;
            }
            $uids = isset($values['filteroption'])
                ? [FilterRecords::OPTION_TABLE . '|' . $values['filteroption'] . '@0' => (int)$record['filteroption']]
                : [];
            $expected = $this->planner->normalize($indexer, $uids);
            if (!$this->planner->isSameConfiguration($record, $expected, $indexer->configuration)) {
                $context->skip('indexer configuration ' . $uid, 'a file cannot express all of its values.');
                continue;
            }
            $same = array_filter(
                $records,
                fn (array $other): bool => $this->planner->isSameConfiguration($other, $expected, $indexer->configuration)
            );
            if (count($same) > 1) {
                $values['replaces'] = $uid;
                $context->warn('indexer configuration ' . $uid . ' is named with "replaces", which only fits this database: another one has the same values.');
            }
            $key = $context->uniqueKey((string)$record['title'], 'indexer');
            $definitions[$key] = $values;
            $context->exported(IndexerDefinitions::TABLE, $uid, $key);
        }

        return $definitions;
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>|null null if a value has no form in a file
     */
    private function values(ExportContext $context, array $record): ?array
    {
        $uid = (int)$record['uid'];
        $values = ['title' => (string)$record['title'], 'type' => (string)$record['type']];
        [$minimal, $error] = $this->build($context, $values);
        if ($minimal === null) {
            $context->skip('indexer configuration ' . $uid, $error);

            return null;
        }
        $defaults = $this->planner->normalize($minimal, []);

        if (($record['type'] ?? '') === 'news' && (int)$record['index_news_category_mode'] === 2) {
            $record[self::CATEGORIES] = implode(',', $this->repository->findSelectedCategories($uid));
            unset($record['index_extnews_category_selection']);
        }
        foreach ($GLOBALS['TCA'][IndexerDefinitions::TABLE]['columns'] as $column => $tca) {
            if (!array_key_exists($column, $record) || in_array($column, self::SKIPPED_COLUMNS, true)) {
                continue;
            }
            $value = str_replace("\r\n", "\n", (string)$record[$column]);
            $type = $tca['config']['type'] ?? '';
            $default = (string)($defaults[$column] ?? $tca['config']['default'] ?? '');
            // Number columns hold "0" without anyone storing it. Only a text can be emptied on purpose.
            $isText = in_array($type, ['input', 'text'], true);
            if ($value === $default || (!$isText && ($value === '' || $value === '0'))) {
                continue;
            }
            if ($column === 'filteroption') {
                $option = $this->repository->findRecord(FilterRecords::OPTION_TABLE, (int)$value);
                $tag = (string)($option['tag'] ?? '');
                if ($option === null || $option['deleted'] || $option['hidden'] || !isset($context->tags[strtolower($tag)])) {
                    $context->skip('indexer configuration ' . $uid, 'no file defines its filter option ' . $value . ', export the filters first.');

                    return null;
                }
                $values[$column] = $tag;
                continue;
            }
            $values[$column] = match (true) {
                in_array($column, self::PAGE_LISTS, true) => array_map(
                    $context->page(...),
                    array_values(array_filter(array_map(intval(...), explode(',', $value))))
                ),
                $column === 'targetpid' => $context->page((int)$value),
                $column === 'directories' => array_values(array_filter(array_map(trim(...), explode("\n", $value)))),
                $column === 'index_content_with_restrictions' && in_array($value, ['yes', 'no'], true) => $value === 'yes',
                $type === 'check' => (bool)$value,
                $type === 'number' && is_numeric($value) => (int)$value,
                default => $value,
            };
        }
        $factor = (float)($record[RankingField::FACTOR] ?? RankingField::NEUTRAL);
        if ($factor !== (float)RankingField::NEUTRAL) {
            $values['ranking_factor'] = $factor;
        }
        if ($record[RankingField::APPLY_TO_FILES] ?? false) {
            $values['ranking_files'] = true;
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $values
     * @return array{IndexerDefinition|null, string} the definition, or why the synchronisation rejects it
     */
    private function build(ExportContext $context, array $values): array
    {
        $definition = new Definition(IndexerDefinitions::SECTION, 'export', $values, new ConfigurationFile('', 'export', true));
        $tags = isset($values['filteroption']) ? [(string)$values['filteroption']] : [];
        [$indexers, $errors] = $this->indexerDefinitions->build([$definition], $context->site, $context->storagePid, $tags);
        if ($errors !== []) {
            return [null, implode(' ', array_map(strval(...), $errors))];
        }

        return [$indexers['export'], ''];
    }
}
