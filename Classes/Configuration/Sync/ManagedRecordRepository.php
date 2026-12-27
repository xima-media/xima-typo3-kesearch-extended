<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * Synonym groups and the tracking table that links them to their files. Writes
 * go past DataHandler, so they work during boot without a backend user.
 */
final readonly class ManagedRecordRepository
{
    public const TRACKING_TABLE = 'tx_ximatypo3kesearchextended_managed';

    private const TABLE = SynonymRepository::TABLE;

    public function __construct(
        private ConnectionPool $connectionPool,
        private ReferenceIndex $referenceIndex,
        private CacheManager $cacheManager,
    ) {
    }

    /**
     * @return list<string> sites with records that belong to a file
     */
    public function findTrackedSites(): array
    {
        $queryBuilder = $this->createQueryBuilder(self::TRACKING_TABLE);

        return array_map(strval(...), $queryBuilder
            ->select('site')
            ->from(self::TRACKING_TABLE)
            ->where($queryBuilder->expr()->neq('source_file', $queryBuilder->createNamedParameter('')))
            ->groupBy('site')
            ->orderBy('site')
            ->executeQuery()
            ->fetchFirstColumn());
    }

    /**
     * Tracking rows of all sites. A row without source file belongs to a
     * definition that was removed.
     *
     * @return list<array<string, mixed>>
     */
    public function findTracking(): array
    {
        $queryBuilder = $this->createQueryBuilder(self::TRACKING_TABLE);

        return $queryBuilder
            ->select('*')
            ->from(self::TRACKING_TABLE)
            ->where($queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter(self::TABLE)))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return array<string, mixed>|null the record, also if it is hidden or deleted
     */
    public function findRecord(int $uid): ?array
    {
        $queryBuilder = $this->createQueryBuilder(self::TABLE);

        return $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative() ?: null;
    }

    /**
     * @return list<array<string, mixed>> records of a page and language that are not deleted
     */
    public function findRecords(int $pageId, int $languageId): array
    {
        $queryBuilder = $this->createQueryBuilder(self::TABLE);

        return $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', 0),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param list<Change> $changes
     */
    public function apply(array $changes): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $tags = [];
        $connection->transactional(function () use ($changes, $connection, &$tags): void {
            foreach ($changes as $change) {
                $recordUid = $change->recordUid;
                if ($change->columns !== []) {
                    $columns = [...$change->columns, 'tstamp' => time()];
                    if ($recordUid === 0) {
                        $connection->insert(self::TABLE, [...$columns, 'crdate' => time()]);
                        $recordUid = (int)$connection->lastInsertId();
                    } else {
                        $connection->update(self::TABLE, $columns, ['uid' => $recordUid]);
                    }
                    $this->referenceIndex->updateRefIndexTable(self::TABLE, $recordUid);
                    array_push($tags, self::TABLE, self::TABLE . '_' . $recordUid);
                    foreach ($change->pageIds as $pageId) {
                        $tags[] = 'pageId_' . $pageId;
                    }
                }
                $tracking = [...$change->tracking, 'record_uid' => $recordUid, 'tstamp' => time()];
                if ($change->trackingUid === 0) {
                    $connection->insert(self::TRACKING_TABLE, [...$tracking, 'tablename' => self::TABLE]);
                } else {
                    $connection->update(self::TRACKING_TABLE, $tracking, ['uid' => $change->trackingUid]);
                }
            }
        });
        if ($tags !== []) {
            $this->cacheManager->flushCachesInGroupByTags('pages', array_values(array_unique($tags)));
        }
    }

    private function createQueryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }
}
