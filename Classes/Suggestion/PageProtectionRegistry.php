<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;

/**
 * What the indexer configurations no longer tell about the page rows with
 * restricted content they wrote: since when the rows of a storage folder are
 * stale, and which folders lost a configuration since then.
 */
final readonly class PageProtectionRegistry
{
    /** By storage folder, since when page rows indexed with restricted content are stale. */
    public const ENDED = 'tx_ximatypo3kesearchextended_unprotected';

    /** Storage folders with a configuration that was edited while it was in use. */
    public const EDITED = 'tx_ximatypo3kesearchextended_protection_edited';

    public function __construct(
        private ConnectionPool $connectionPool,
        private Registry $registry,
    ) {
    }

    /**
     * @param array<string, mixed> $configuration
     * @return list<int> storage folders whose page rows it writes with restricted content
     */
    public static function protectedFolders(array $configuration): array
    {
        return ($configuration['type'] ?? '') === 'page' && ($configuration['index_content_with_restrictions'] ?? '') === 'yes'
            ? GeneralUtility::intExplode(',', (string)($configuration['storagepid'] ?? ''), true)
            : [];
    }

    /**
     * @return list<array<string, mixed>> all backend configurations, also hidden and deleted ones
     */
    public function findRecords(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexerDefinitions::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select('type', 'index_content_with_restrictions', 'storagepid', 'hidden', 'deleted')
            ->from(IndexerDefinitions::TABLE)
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return array<int, int> time by storage folder
     */
    public function findEnded(): array
    {
        return array_map(intval(...), $this->find(self::ENDED));
    }

    /**
     * @return array<int, string> mark of the last edit by storage folder
     */
    public function findEdited(): array
    {
        return array_map(strval(...), $this->find(self::EDITED));
    }

    /**
     * @param array<string, mixed> $configuration before it is changed
     */
    public function markAsEdited(array $configuration): void
    {
        foreach (self::protectedFolders($configuration) as $folder) {
            $this->registry->set(self::EDITED, (string)$folder, StringUtility::getUniqueId());
        }
    }

    /**
     * Only while the indexer is idle: a running one still writes protected rows.
     *
     * An edit whose mark is set may not be written yet. It keeps the mark, as
     * the indexer can still run with the record as it was.
     *
     * @param list<int> $folders
     */
    public function end(array $folders): void
    {
        if ($folders === []) {
            return;
        }
        $marks = $this->findEdited();
        foreach ($this->findRecords() as $record) {
            if (!$record['hidden'] && !$record['deleted']) {
                $marks = array_diff_key($marks, array_flip(self::protectedFolders($record)));
            }
        }
        foreach ($folders as $folder) {
            $this->registry->set(self::ENDED, (string)$folder, time());
            if (isset($marks[$folder])) {
                // Not through the Registry, which would also remove a mark set meanwhile.
                $this->connectionPool->getConnectionForTable('sys_registry')->delete(
                    'sys_registry',
                    ['entry_namespace' => self::EDITED, 'entry_key' => (string)$folder, 'entry_value' => serialize($marks[$folder])]
                );
            }
        }
    }

    /**
     * Read from the table, as the Registry does not see what another process
     * wrote after its first read.
     *
     * @return array<int, mixed> value by storage folder
     */
    private function find(string $namespace): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_registry');
        $entries = $queryBuilder
            ->select('entry_key', 'entry_value')
            ->from('sys_registry')
            ->where($queryBuilder->expr()->eq('entry_namespace', $queryBuilder->createNamedParameter($namespace)))
            ->orderBy('entry_key')
            ->executeQuery()
            ->fetchAllKeyValue();
        $values = [];
        foreach ($entries as $folder => $value) {
            $values[(int)$folder] = unserialize((string)$value, ['allowed_classes' => false]);
        }

        return $values;
    }
}
