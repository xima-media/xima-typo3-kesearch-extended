<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Hook;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtectionRegistry;

/**
 * Remembers the storage folders of an indexer configuration in use before an
 * editor changes or deletes it, as the record does not tell them afterwards.
 * The folders it protects after the change are remembered as well: another save
 * that has read the record before may already be about to hide it.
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
     *
     * @param array<string, mixed> $changedFields
     */
    public function processDatamap_postProcessFieldArray(string $status, string $table, string|int $id, array $changedFields): void
    {
        $this->markFolders($table, $id, $changedFields);
    }

    public function processCmdmap_preProcess(string $command, string $table, string|int $id): void
    {
        if ($command === 'delete') {
            $this->markFolders($table, $id);
        }
    }

    /**
     * @param array<string, mixed> $changedFields
     */
    private function markFolders(string $table, string|int $id, array $changedFields = []): void
    {
        if ($table !== IndexerDefinitions::TABLE || $this->repository->findTracking(IndexerDefinitions::TABLE) === []) {
            return;
        }
        $record = $this->repository->findRecord($table, (int)$id) ?? ['hidden' => 0, 'deleted' => 0];
        foreach ([$record, [...$record, ...$changedFields]] as $configuration) {
            if (!$configuration['hidden'] && !$configuration['deleted']) {
                $this->registry->markAsEdited($configuration);
            }
        }
    }
}
