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
 *
 * @internal
 */
final readonly class PageProtectionRegistry
{
    /** By storage folder, since when page rows indexed with restricted content are stale. */
    public const ENDED = 'tx_ximatypo3kesearchextended_unprotected';

    /**
     * By storage folder and save, the edits of a configuration in use, and the
     * indexing runs that wrote restricted content. The value is the time until
     * which the save may still have to write the record, or 0 once it did.
     */
    public const EDITED = 'tx_ximatypo3kesearchextended_protection_edited';

    /** Far longer than a save takes, only an aborted one gets there. */
    private const SECONDS_TO_SAVE = 3600;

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
        $ended = [];
        foreach ($this->find(self::ENDED) as $folder => $time) {
            $ended[(int)$folder] = $time;
        }

        return $ended;
    }

    /**
     * @return array<int, non-empty-array<int>> marks of the edits by storage folder
     */
    public function findEdited(): array
    {
        $edited = [];
        foreach ($this->find(self::EDITED) as $mark => $savingUntil) {
            $edited[(int)$mark][$mark] = $savingUntil;
        }

        return $edited;
    }

    /**
     * @param non-empty-array<int> $marks of a storage folder
     */
    public static function isBeingSaved(array $marks): bool
    {
        return max($marks) > time();
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public function markFolders(array $configuration): void
    {
        $this->finishSave($this->startSave(self::protectedFolders($configuration)));
    }

    /**
     * Until the save is finished, the protection of its folders does not end:
     * nobody else can see yet that the record is about to protect them. The new
     * marks replace those of finished saves.
     *
     * @param list<int> $folders
     * @return list<string> marks to finish the save with
     */
    public function startSave(array $folders): array
    {
        // Read before the own marks are set, so that two saves never replace each other's.
        $edited = $this->findEdited();
        $marks = [];
        foreach ($folders as $folder) {
            $marks[] = $mark = $folder . ':' . StringUtility::getUniqueId();
            $this->registry->set(self::EDITED, $mark, time() + self::SECONDS_TO_SAVE);
            foreach (array_keys($edited[$folder] ?? [], 0, true) as $finishedMark) {
                $this->registry->remove(self::EDITED, (string)$finishedMark);
            }
        }

        return $marks;
    }

    /**
     * @param list<string> $marks
     */
    public function finishSave(array $marks): void
    {
        foreach ($marks as $mark) {
            $this->registry->set(self::EDITED, $mark, 0);
        }
    }

    /**
     * Only while the indexer is idle, or at the end of its run: a running one
     * still writes protected rows.
     *
     * The marks of a folder stay while a save is not finished or a record
     * protects it, as the indexer can still run with that record.
     *
     * @param list<int> $folders
     * @param int $unprotectedSince page rows up to this time are stale
     */
    public function end(array $folders, int $unprotectedSince): void
    {
        if ($folders === []) {
            return;
        }
        // Before the records: what a finished save has written is then seen.
        $edited = array_filter($this->findEdited(), static fn (array $marks): bool => !self::isBeingSaved($marks));
        foreach ($this->findRecords() as $record) {
            if (!$record['hidden'] && !$record['deleted']) {
                $edited = array_diff_key($edited, array_flip(self::protectedFolders($record)));
            }
        }
        foreach ($folders as $folder) {
            $this->registry->set(self::ENDED, (string)$folder, $unprotectedSince);
            foreach (array_keys($edited[$folder] ?? []) as $mark) {
                $this->registry->remove(self::EDITED, (string)$mark);
            }
        }
    }

    /**
     * Read from the table, as the Registry does not see what another process
     * wrote after its first read.
     *
     * @return array<string|int, int> value by key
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

        return array_map(static fn (mixed $value): int => (int)unserialize((string)$value, ['allowed_classes' => false]), $entries);
    }
}
