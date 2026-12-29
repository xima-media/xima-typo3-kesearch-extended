<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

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
            ? GeneralUtility::intExplode(',', (string)$configuration['storagepid'], true)
            : [];
    }

    /**
     * @return array<int, int> time by storage folder
     */
    public function findEnded(): array
    {
        return $this->find(self::ENDED);
    }

    /**
     * @return array<int, int> time by storage folder
     */
    public function findEdited(): array
    {
        return $this->find(self::EDITED);
    }

    /**
     * @param array<string, mixed> $configuration before it is changed
     */
    public function markAsEdited(array $configuration): void
    {
        foreach (self::protectedFolders($configuration) as $folder) {
            $this->registry->set(self::EDITED, (string)$folder, time());
        }
    }

    /**
     * Only while the indexer is idle: a running one still writes protected rows.
     *
     * @param list<int> $folders
     */
    public function end(array $folders): void
    {
        foreach ($folders as $folder) {
            $this->registry->set(self::ENDED, (string)$folder, time());
            $this->registry->remove(self::EDITED, (string)$folder);
        }
    }

    /**
     * Read from the table, as the Registry does not see what another process
     * wrote after its first read.
     *
     * @return array<int, int>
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
        $times = [];
        foreach ($entries as $folder => $value) {
            $times[(int)$folder] = (int)unserialize((string)$value, ['allowed_classes' => false]);
        }

        return $times;
    }
}
