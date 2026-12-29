<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Hook;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtectionRegistry;

/**
 * Remembers the storage folders of an indexer configuration in use before an
 * editor changes or deletes it, as the record does not tell them afterwards.
 *
 * Only where files manage indexer configurations: their synchronisation ends
 * the protection of these folders.
 */
final readonly class PageProtectionHook
{
    public function __construct(
        private ManagedRecordRepository $repository,
        private PageProtectionRegistry $registry,
    ) {
    }

    /**
     * The last hook before the write, so that the record is as the indexer sees it until then.
     */
    public function processDatamap_postProcessFieldArray(string $status, string $table, string|int $id): void
    {
        $this->markAsEdited($table, $id);
    }

    public function processCmdmap_preProcess(string $command, string $table, string|int $id): void
    {
        if ($command === 'delete') {
            $this->markAsEdited($table, $id);
        }
    }

    private function markAsEdited(string $table, string|int $id): void
    {
        if ($table !== IndexerDefinitions::TABLE || (int)$id === 0 || $this->repository->findTracking(IndexerDefinitions::TABLE) === []) {
            return;
        }
        $record = $this->repository->findRecord($table, (int)$id);
        if ($record !== null && !$record['hidden'] && !$record['deleted']) {
            $this->registry->markAsEdited($record);
        }
    }
}
