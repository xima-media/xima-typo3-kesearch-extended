<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Change;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;

/**
 * What the tracking table says about a record, compared with the record as it is now.
 *
 * @internal
 */
final readonly class ManagedRecordStates
{
    public function __construct(
        private ManagedRecordRepository $repository,
    ) {
    }

    /**
     * @return ManagedRecordState|null null for a record no file has ever owned
     */
    public function find(string $table, int $uid): ?ManagedRecordState
    {
        $isIndexer = $table === IndexerDefinitions::TABLE;
        if (!$isIndexer && !in_array($table, $this->repository->managedTables(), true)) {
            return null;
        }
        $tracking = $this->repository->findTrackingOfRecord($table, $uid);
        $record = $tracking === null ? null : $this->repository->findRecord($table, $uid);
        if ($record === null) {
            return null;
        }
        if ($tracking['source_file'] === '') {
            return new ManagedRecordState(ManagedStatus::FileRemoved);
        }

        $payload = (string)$tracking['payload'];
        $hasHash = (string)$tracking['record_hash'] !== '';
        if ($isIndexer && $payload !== '') {
            // An indexer configuration has no columns: the file takes the place of the whole record.
            $columns = null;
        } elseif (!$hasHash) {
            // A disabled definition only enforces that the record stays hidden.
            $columns = ['hidden'];
        } else {
            $columns = array_values(array_map(strval(...), (array)json_decode($payload, true)));
        }
        $isOutOfSync = $hasHash
            ? $payload === '' || Change::hash($this->withoutUnmanagedOptions($record), array_flip($columns ?? [])) !== $tracking['record_hash']
            : !$record['hidden'];

        return new ManagedRecordState(
            $isOutOfSync ? ManagedStatus::OutOfSync : ManagedStatus::Managed,
            (string)$tracking['source_file'],
            $columns,
        );
    }

    /**
     * Categories and editors add options to a filter, which the files leave alone.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private function withoutUnmanagedOptions(array $record): array
    {
        if (!isset($record['options'])) {
            return $record;
        }
        $managed = [];
        foreach ($this->repository->findTracking(FilterRecords::OPTION_TABLE) as $row) {
            if ($row['source_file'] !== '') {
                $managed[] = (string)$row['record_uid'];
            }
        }
        $record['options'] = implode(',', array_intersect(explode(',', (string)$record['options']), $managed));

        return $record;
    }
}
