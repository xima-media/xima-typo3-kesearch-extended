<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use Tpwd\KeSearch\Service\IndexerConfigurationService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;

/**
 * Tells which storage folders may hold page rows with restricted content.
 *
 * Hidden and deleted configurations count too, because the rows they wrote stay
 * in the index until a full indexing run. Once the protection of the folder
 * ended, only an edit of a configuration in use can leave such rows behind.
 */
final readonly class PageProtection
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private PageProtectionRegistry $registry,
        private IndexerConfigurationService $indexerConfigurations,
    ) {
    }

    /**
     * @return array{folders: list<int>, unprotectedSince: array<int, int>} folders to leave out, and since when the rows of others are stale
     */
    public function read(): array
    {
        $protection = $this->readFolders();
        $folders = array_keys($protection['inUse'] + $protection['left']);
        sort($folders);

        return ['folders' => $folders, 'unprotectedSince' => $protection['ended']];
    }

    /**
     * @return list<int> folders that no configuration in use protects any more, but whose protection did not end yet
     */
    public function findFoldersToEnd(): array
    {
        $protection = $this->readFolders();

        return array_keys(array_diff_key($protection['left'], $protection['inUse']));
    }

    /**
     * An edit is marked before it is written, and a mark is removed together
     * with the end of the protection. Reading in the same order misses neither.
     *
     * @return array{inUse: array<int, int>, left: array<int, int>, ended: array<int, int>} by storage folder
     */
    private function readFolders(): array
    {
        $inUse = [];
        $unused = [];
        foreach ($this->findRecords() as $record) {
            $folders = array_flip(PageProtectionRegistry::protectedFolders($record));
            if ($record['hidden'] || $record['deleted']) {
                $unused += $folders;
            } else {
                $inUse += $folders;
            }
        }
        // Configurations from files have no record.
        foreach ($this->indexerConfigurations->getConfigurations() as $configuration) {
            $inUse += array_flip(PageProtectionRegistry::protectedFolders($configuration));
        }
        $edited = $this->registry->findEdited();
        $ended = $this->registry->findEnded();

        return ['inUse' => $inUse, 'left' => $edited + array_diff_key($unused, $ended), 'ended' => $ended];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findRecords(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexerDefinitions::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select('type', 'index_content_with_restrictions', 'storagepid', 'hidden', 'deleted')
            ->from(IndexerDefinitions::TABLE)
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
