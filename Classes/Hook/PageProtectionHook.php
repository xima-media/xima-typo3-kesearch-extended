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
final class PageProtectionHook
{
    /** @var array<string|int, list<list<string>>> marks of the unfinished saves by record, as a hook can save it again */
    private array $saves = [];

    public function __construct(
        private readonly ManagedRecordRepository $repository,
        private readonly PageProtectionRegistry $registry,
    ) {
    }

    /**
     * The last hook before the write, so that the record is as the indexer sees it until then.
     *
     * @param array<string, mixed> $changedFields
     */
    public function processDatamap_postProcessFieldArray(string $status, string $table, string|int $id, array $changedFields): void
    {
        if ($table === IndexerDefinitions::TABLE) {
            $this->saves[$id][] = $this->registry->startSave($this->findFolders($id, $changedFields));
        }
    }

    /**
     * Also called if no field has changed.
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, string|int $id): void
    {
        if ($table === IndexerDefinitions::TABLE && isset($this->saves[$id])) {
            $this->registry->finishSave(array_pop($this->saves[$id]) ?? []);
        }
    }

    public function processCmdmap_preProcess(string $command, string $table, string|int $id): void
    {
        if ($table === IndexerDefinitions::TABLE && $command === 'delete') {
            $this->registry->finishSave($this->registry->startSave($this->findFolders($id)));
        }
    }

    /**
     * @param array<string, mixed> $changedFields
     * @return list<int> storage folders the record protects before or after the save
     */
    private function findFolders(string|int $id, array $changedFields = []): array
    {
        if ($this->repository->findTracking(IndexerDefinitions::TABLE) === []) {
            return [];
        }
        $record = $this->repository->findRecord(IndexerDefinitions::TABLE, (int)$id) ?? ['hidden' => 0, 'deleted' => 0];
        $inUse = array_filter(
            [$record, [...$record, ...$changedFields]],
            static fn (array $configuration): bool => !$configuration['hidden'] && !$configuration['deleted']
        );

        return array_values(array_unique(array_merge(...array_map(PageProtectionRegistry::protectedFolders(...), array_values($inUse)))));
    }
}
