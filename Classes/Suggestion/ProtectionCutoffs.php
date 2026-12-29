<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;

/**
 * By storage folder, since when its page rows indexed with restricted content
 * are stale, 0 if its protection never ended, and the backend configurations
 * that protected the folder and may have been edited since. The uids are kept because the columns of a configuration no longer tell
 * what it indexed before somebody edited it.
 */
final readonly class ProtectionCutoffs
{
    public const REGISTRY_NAMESPACE = 'tx_ximatypo3kesearchextended_unprotected';

    public function __construct(
        private ConnectionPool $connectionPool,
        private Registry $registry,
    ) {
    }

    /**
     * Read from the table, as the Registry does not see what another process
     * wrote after its first read.
     *
     * @return array<int, array{since: int, records: list<int>}>
     */
    public function findAll(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_registry');
        $entries = $queryBuilder
            ->select('entry_key', 'entry_value')
            ->from('sys_registry')
            ->where($queryBuilder->expr()->eq('entry_namespace', $queryBuilder->createNamedParameter(self::REGISTRY_NAMESPACE)))
            ->orderBy('entry_key')
            ->executeQuery()
            ->fetchAllKeyValue();
        $cutoffs = [];
        foreach ($entries as $folder => $value) {
            $cutoffs[(int)$folder] = unserialize((string)$value, ['allowed_classes' => false]);
        }

        return $cutoffs;
    }

    /**
     * Only while the indexer is idle: a running one still writes protected rows.
     *
     * @param list<int> $folders
     */
    public function set(array $folders): void
    {
        $cutoffs = $this->findAll();
        foreach ($folders as $folder) {
            $this->registry->set(self::REGISTRY_NAMESPACE, (string)$folder, [
                'since' => time(),
                'records' => $this->findRecords($folder, $cutoffs[$folder]['records'] ?? []),
            ]);
        }
    }

    /**
     * Remembers the folders these backend configurations protect, before an
     * edit hides that they did.
     *
     * @param list<int> $uids
     */
    public function watch(array $uids): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexerDefinitions::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $storageFolders = $queryBuilder
            ->select('uid', 'storagepid')
            ->from(IndexerDefinitions::TABLE)
            ->where(
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter('page')),
                $queryBuilder->expr()->eq('index_content_with_restrictions', $queryBuilder->createNamedParameter('yes')),
            )
            ->executeQuery()
            ->fetchAllKeyValue();
        $cutoffs = $this->findAll();
        foreach ($storageFolders as $uid => $folders) {
            foreach (GeneralUtility::intExplode(',', (string)$folders, true) as $folder) {
                $cutoff = $cutoffs[$folder] ?? ['since' => 0, 'records' => []];
                if (!in_array((int)$uid, $cutoff['records'], true)) {
                    $cutoff['records'][] = (int)$uid;
                    $cutoffs[$folder] = $cutoff;
                    $this->registry->set(self::REGISTRY_NAMESPACE, (string)$folder, $cutoff);
                }
            }
        }
    }

    /**
     * @param list<int> $knownRecords
     * @return list<int> those of the known records that still exist, and all of the folder that protect it or are not in use, like the replaced ones
     */
    private function findRecords(int $folder, array $knownRecords): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexerDefinitions::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return array_map(intval(...), $queryBuilder
            ->select('uid')
            ->from(IndexerDefinitions::TABLE)
            ->where($queryBuilder->expr()->or(
                $queryBuilder->expr()->and(
                    $queryBuilder->expr()->inSet('storagepid', $queryBuilder->createNamedParameter($folder, Connection::PARAM_INT)),
                    $queryBuilder->expr()->or(
                        $queryBuilder->expr()->eq('hidden', 1),
                        $queryBuilder->expr()->eq('deleted', 1),
                        $queryBuilder->expr()->and(
                            $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter('page')),
                            $queryBuilder->expr()->eq('index_content_with_restrictions', $queryBuilder->createNamedParameter('yes')),
                        ),
                    ),
                ),
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($knownRecords, Connection::PARAM_INT_ARRAY)),
            ))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchFirstColumn());
    }
}
