<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External;

use Tpwd\KeSearch\Indexer\IndexerBase;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The custom indexer hook of ke_search, which runs for every indexer
 * configuration. ke_search creates it with its runner, outside the service
 * container, and reads the errors of the report from IndexerBase.
 *
 * Incremental runs skip external sources: they delete nothing, so the rows of
 * the last full run stay as they are.
 *
 * @internal
 */
final class ExternalSourceIndexerHook extends IndexerBase
{
    /**
     * @param array<array-key, mixed> $indexerConfig
     */
    public function customIndexer(array $indexerConfig, IndexerRunner $indexerRunner): string
    {
        if (!SourceConfiguration::isExternalSource($indexerConfig)) {
            return '';
        }
        $report = GeneralUtility::makeInstance(ExternalSourceIndexer::class)->index($indexerConfig, $indexerRunner);
        $this->addError($report->errors);

        return $report->message;
    }

    /**
     * @param array<array-key, mixed> $indexerConfig
     */
    public function startIncrementalIndexing(array $indexerConfig, IndexerRunner $indexerRunner): string
    {
        if (!SourceConfiguration::isExternalSource($indexerConfig)) {
            return '';
        }
        $this->indexingMode = self::INDEXING_MODE_INCREMENTAL;

        return 'Skipped: external sources are only indexed in full runs.';
    }
}
