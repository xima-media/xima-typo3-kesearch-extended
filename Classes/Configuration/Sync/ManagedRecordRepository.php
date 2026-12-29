<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use Tpwd\KeSearch\Lib\SearchHelper;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Suggestion\ProtectionCutoffs;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * The managed records and the tracking table that links them to their files.
 * Writes go past DataHandler, so they work during boot without a backend user.
 */
final readonly class ManagedRecordRepository
{
    public const TRACKING_TABLE = 'tx_ximatypo3kesearchextended_managed';

    private const TABLES = [SynonymRepository::TABLE, FilterRecords::TABLE, FilterRecords::OPTION_TABLE];

    public function __construct(
        private ConnectionPool $connectionPool,
        private ReferenceIndex $referenceIndex,
        private CacheManager $cacheManager,
        private ProtectionCutoffs $protectionCutoffs,
    ) {
    }

    /**
     * @return list<string> tables of the records of the record types
     */
    public function managedTables(): array
    {
        return self::TABLES;
    }

    /**
     * @return list<array<string, mixed>> visible live pages of the default language with a ranking factor
     */
    public function findRankedPages(): array
    {
        $queryBuilder = $this->createQueryBuilder('pages');

        return $queryBuilder
            ->select('uid', RankingField::FACTOR)
            ->from('pages')
            ->where(
                $queryBuilder->expr()->isNotNull(RankingField::FACTOR),
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->eq('hidden', 0),
                $queryBuilder->expr()->eq('sys_language_uid', 0),
                $queryBuilder->expr()->eq('t3ver_wsid', 0),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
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
     * @param string $tables tables of the records, all tables of record types if none
     * @return list<array<string, mixed>>
     */
    public function findTracking(string ...$tables): array
    {
        $queryBuilder = $this->createQueryBuilder(self::TRACKING_TABLE);

        return $queryBuilder
            ->select('*')
            ->from(self::TRACKING_TABLE)
            ->where($queryBuilder->expr()->in('tablename', $queryBuilder->createNamedParameter($tables === [] ? self::TABLES : array_values($tables), Connection::PARAM_STR_ARRAY)))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return array<string, mixed>|null tracking row of a record, one of a current definition if there are several
     */
    public function findTrackingOfRecord(string $table, int $recordUid): ?array
    {
        $queryBuilder = $this->createQueryBuilder(self::TRACKING_TABLE);

        return $queryBuilder
            ->select('*')
            ->from(self::TRACKING_TABLE)
            ->where(
                $queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->eq('record_uid', $queryBuilder->createNamedParameter($recordUid, Connection::PARAM_INT)),
            )
            ->orderBy('source_file', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative() ?: null;
    }

    /**
     * @return list<array<string, mixed>> tracking rows of the pages that have a ranking factor from a file
     */
    public function findPageRankings(): array
    {
        $queryBuilder = $this->createQueryBuilder(self::TRACKING_TABLE);

        return $queryBuilder
            ->select('record_uid', 'payload')
            ->from(self::TRACKING_TABLE)
            ->where(
                $queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter('pages')),
                $queryBuilder->expr()->neq('payload', $queryBuilder->createNamedParameter('')),
            )
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return array<string, mixed>|null the record, also if it is hidden or deleted
     */
    public function findRecord(string $table, int $uid): ?array
    {
        $queryBuilder = $this->createQueryBuilder($table);

        return $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative() ?: null;
    }

    /**
     * @return list<array<string, mixed>> records of a page and language, or all languages, that are not deleted
     */
    public function findRecords(string $table, int $pageId, ?int $languageId = null): array
    {
        $language = $languageId === null ? [] : ['sys_language_uid' => $languageId];

        return $this->findNotDeleted($table, ['pid' => $pageId, ...$language]);
    }

    /**
     * @return list<array<string, mixed>> translations that are not deleted
     */
    public function findTranslations(string $table, int $parentUid, ?int $languageId = null): array
    {
        $language = $languageId === null ? [] : ['sys_language_uid' => $languageId];

        return $this->findNotDeleted($table, ['l10n_parent' => $parentUid, ...$language]);
    }

    /**
     * @param list<int> $uids
     * @return list<array<string, mixed>> those of the records that are not deleted
     */
    public function findRecordsByUids(string $table, array $uids): array
    {
        return $uids === [] ? [] : $this->findNotDeleted($table, ['uid' => $uids]);
    }

    /**
     * @return list<array<string, mixed>> records of any language that are not deleted and list the uid
     */
    public function findRecordsListing(string $table, string $column, int $uid): array
    {
        $queryBuilder = $this->createQueryBuilder($table);

        return $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->inSet($column, $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', 0),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return list<array<string, mixed>> indexer configurations that are not deleted
     */
    public function findIndexerConfigurations(): array
    {
        return $this->findNotDeleted(IndexerDefinitions::TABLE, []);
    }

    /**
     * @return list<int> categories of an indexer configuration created in the backend
     */
    public function findSelectedCategories(int $indexerConfigurationUid): array
    {
        $queryBuilder = $this->createQueryBuilder('sys_category_record_mm');

        return array_map(intval(...), $queryBuilder
            ->select('uid_local')
            ->from('sys_category_record_mm')
            ->where(
                $queryBuilder->expr()->eq('uid_foreign', $queryBuilder->createNamedParameter($indexerConfigurationUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter(IndexerDefinitions::TABLE)),
            )
            ->executeQuery()
            ->fetchFirstColumn());
    }

    public function pageExists(int $pageId): bool
    {
        return $this->findNotDeleted('pages', ['uid' => $pageId]) !== [];
    }

    /**
     * One transaction has to cover a site: it cannot span two databases.
     *
     * @param list<Change> $changes
     */
    public function assertOneConnection(array $changes): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TRACKING_TABLE);
        foreach ($changes as $change) {
            $tables = $change->columns === [] ? [] : [$change->table];
            // The cutoff of an ending protection is kept in the registry.
            if ($change->unprotectedFolders !== []) {
                $tables[] = 'sys_registry';
            }
            foreach ($tables as $table) {
                if ($this->connectionPool->getConnectionForTable($table) !== $connection) {
                    throw new \RuntimeException('The table ' . $table . ' is mapped to another database connection than ' . self::TRACKING_TABLE . ', which is not supported.', 1798400000);
                }
            }
        }
    }

    /**
     * @param list<Change> $changes
     * @param array<string, int> $uids uids of the existing records by table and identity
     */
    public function apply(array $changes, array $uids): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TRACKING_TABLE);
        $tags = [];
        $connection->transactional(function () use ($changes, $uids, $connection, &$tags): void {
            $this->watchProtection($changes);
            // New records first, so that every reference between records can be resolved.
            $created = [];
            foreach ($changes as $index => $change) {
                if ($change->recordUid === 0 && $change->columns !== []) {
                    $columns = array_filter($change->columns, static fn (mixed $value): bool => !$value instanceof Reference);
                    $connection->insert($change->table, [...$columns, 'crdate' => time(), 'tstamp' => time()]);
                    $uids[$change->key] = $created[$index] = (int)$connection->lastInsertId();
                }
            }
            foreach ($changes as $index => $change) {
                $recordUid = $created[$index] ?? $change->recordUid;
                if ($change->columns !== []) {
                    $columns = (array)Reference::resolveColumns($change->columns, $uids);
                    // The page protection depends on when somebody edited an indexer configuration.
                    if ($change->table !== IndexerDefinitions::TABLE) {
                        $columns['tstamp'] = time();
                    }
                    $connection->update($change->table, $columns, ['uid' => $recordUid]);
                    // Only new options get a slug: filter URLs of existing ones stay.
                    if (isset($created[$index]) && $change->table === FilterRecords::OPTION_TABLE) {
                        $record = (array)$this->findRecord($change->table, $recordUid);
                        $connection->update($change->table, ['slug' => SearchHelper::createFilterOptionSlug($record)], ['uid' => $recordUid]);
                    }
                    $this->referenceIndex->updateRefIndexTable($change->table, $recordUid);
                    array_push($tags, $change->table, $change->table . '_' . $recordUid);
                    foreach ($change->pageIds as $pageId) {
                        $tags[] = 'pageId_' . $pageId;
                    }
                }
                if ($change->tracking === []) {
                    continue;
                }
                $tracking = [...(array)Reference::resolveColumns($change->tracking, $uids), 'record_uid' => $recordUid, 'tstamp' => time()];
                if ($change->payload !== []) {
                    $tracking['payload'] = json_encode(Reference::resolveColumns($change->payload, $uids), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
                }
                if ($change->managedColumns !== []) {
                    $tracking['record_hash'] = Change::recordHash($change->managedColumns, $uids);
                    // The backend locks these fields and compares them with the hash.
                    $tracking['payload'] = json_encode(array_keys($change->managedColumns), JSON_THROW_ON_ERROR);
                }
                if ($change->trackingUid === 0) {
                    $connection->insert(self::TRACKING_TABLE, [...$tracking, 'tablename' => $change->table]);
                } else {
                    $connection->update(self::TRACKING_TABLE, $tracking, ['uid' => $change->trackingUid]);
                }
            }
            // After all replaced configurations are hidden, as these are watched from now on.
            $unprotectedFolders = array_merge(...array_map(static fn (Change $change): array => $change->unprotectedFolders, $changes));
            if ($unprotectedFolders !== []) {
                $this->protectionCutoffs->set(array_values(array_unique($unprotectedFolders)));
            }
        });
        if ($tags !== []) {
            $this->cacheManager->flushCachesInGroupByTags('pages', array_values(array_unique($tags)));
        }
    }

    /**
     * A change may drop the only link to a configuration.
     *
     * @param list<Change> $changes
     */
    private function watchProtection(array $changes): void
    {
        $indexerChanges = array_filter($changes, static fn (Change $change): bool => $change->table === IndexerDefinitions::TABLE);
        if ($indexerChanges !== []) {
            $this->protectionCutoffs->watch([
                ...array_map(intval(...), array_column($this->findTracking(IndexerDefinitions::TABLE), 'record_uid')),
                ...array_values(array_map(static fn (Change $change): int => $change->recordUid, $indexerChanges)),
            ]);
        }
    }

    /**
     * @param array<string, int|list<int>> $values
     * @return list<array<string, mixed>>
     */
    private function findNotDeleted(string $table, array $values): array
    {
        $queryBuilder = $this->createQueryBuilder($table);
        $queryBuilder->select('*')->from($table)->where($queryBuilder->expr()->eq('deleted', 0))->orderBy('uid');
        foreach ($values as $column => $value) {
            $queryBuilder->andWhere(is_array($value)
                ? $queryBuilder->expr()->in($column, $queryBuilder->createNamedParameter($value, Connection::PARAM_INT_ARRAY))
                : $queryBuilder->expr()->eq($column, $queryBuilder->createNamedParameter($value, Connection::PARAM_INT)));
        }

        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }

    private function createQueryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }
}
