<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use Tpwd\KeSearch\Service\IndexerConfigurationService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;

/**
 * Tells which storage folders may hold page rows with restricted content.
 *
 * Hidden and deleted configurations count too, because the rows they wrote stay
 * in the index until a full indexing run. One that did not change since the
 * cutoff of its folder has written no rows after that. One that did change may
 * have been in use meanwhile, whatever it looks like now.
 */
final readonly class PageProtection
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private ProtectionCutoffs $cutoffs,
        private IndexerConfigurationService $indexerConfigurations,
    ) {
    }

    /**
     * @return array{folders: list<int>, unprotectedSince: array<int, int>} folders to leave out, and since when the rows of others are stale
     */
    public function read(): array
    {
        $records = $this->findRecords();
        $foldersInUse = $this->findFoldersInUse($records);
        // Last, so that a protection that ends meanwhile is seen either way.
        $cutoffs = $this->cutoffs->findAll();
        $folders = array_keys($foldersInUse + $this->findLastChanges($records, $cutoffs));
        sort($folders);

        return ['folders' => $folders, 'unprotectedSince' => array_map(static fn (array $cutoff): int => $cutoff['since'], $cutoffs)];
    }

    /**
     * Folders that are only left out because a backend configuration changed
     * after a file took its place. A change in the current second is not over
     * yet: a cutoff could not be told apart from it.
     *
     * @param list<int> $linkedUids backend configurations a file took the place of
     * @return list<int> folders that need a new cutoff
     */
    public function findFoldersChangedByHand(array $linkedUids): array
    {
        $cutoffs = $this->cutoffs->findAll();
        $records = $this->findRecords();
        $managedFolders = $cutoffs;
        // A watched configuration may have moved to a folder without a cutoff.
        $managedUids = [...$linkedUids, ...array_merge(...array_column($cutoffs, 'records'))];
        foreach (array_intersect_key($records, array_flip($managedUids)) as $record) {
            $managedFolders += array_flip($this->protectedFolders($record));
        }
        $changes = array_diff_key(
            array_intersect_key($this->findLastChanges($records, $cutoffs), $managedFolders),
            $this->findFoldersInUse($records)
        );

        return array_keys(array_filter($changes, static fn (int $changedAt): bool => $changedAt < time()));
    }

    /**
     * @return array<int, array<string, mixed>> all backend configurations by uid
     */
    private function findRecords(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexerDefinitions::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return array_column($queryBuilder
            ->select('uid', 'type', 'index_content_with_restrictions', 'storagepid', 'hidden', 'deleted', 'tstamp')
            ->from(IndexerDefinitions::TABLE)
            ->executeQuery()
            ->fetchAllAssociative(), null, 'uid');
    }

    /**
     * @param array<int, array<string, mixed>> $records
     * @return array<int, true> by folder
     */
    private function findFoldersInUse(array $records): array
    {
        $visibleRecords = array_filter($records, static fn (array $record): bool => !$record['hidden'] && !$record['deleted']);
        $folders = [];
        // Configurations from files have no record.
        foreach ([...$visibleRecords, ...$this->indexerConfigurations->getConfigurations()] as $configuration) {
            $folders += array_fill_keys($this->protectedFolders($configuration), true);
        }

        return $folders;
    }

    /**
     * @param array<int, array<string, mixed>> $records
     * @param array<int, array{since: int, records: list<int>}> $cutoffs
     * @return array<int, int> by folder, the last change of its configurations if it is not before the cutoff
     */
    private function findLastChanges(array $records, array $cutoffs): array
    {
        $changes = [];
        foreach ($records as $record) {
            if ($record['hidden'] || $record['deleted']) {
                foreach ($this->protectedFolders($record) as $folder) {
                    $changes[$folder] = max($changes[$folder] ?? 0, (int)$record['tstamp']);
                }
            }
        }
        foreach ($cutoffs as $folder => $cutoff) {
            foreach ($cutoff['records'] as $uid) {
                // Nothing tells when a record was removed from the database.
                $changes[$folder] = max($changes[$folder] ?? 0, (int)($records[$uid]['tstamp'] ?? $cutoff['since']));
            }
        }

        return array_filter(
            $changes,
            static fn (int $changedAt, int $folder): bool => $changedAt >= ($cutoffs[$folder]['since'] ?? 0),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * @param array<string, mixed> $configuration
     * @return list<int>
     */
    private function protectedFolders(array $configuration): array
    {
        return $configuration['type'] === 'page' && ($configuration['index_content_with_restrictions'] ?? '') === 'yes'
            ? GeneralUtility::intExplode(',', (string)$configuration['storagepid'], true)
            : [];
    }
}
