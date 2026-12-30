<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\EndTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;

/**
 * Pinned results are stored on the same pages as the index rows they apply to,
 * so every site only gets its own ones and its own language IDs.
 *
 * @internal
 */
final readonly class PinnedResultRepository
{
    public const TABLE = 'tx_ximatypo3kesearchextended_pinned_result';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param list<int> $pageIds
     * @return list<PinnedResult>
     */
    public function findByPagesAndLanguage(array $pageIds, int $languageId): array
    {
        if ($pageIds === []) {
            return [];
        }
        $rows = $this->createQuery($pageIds, $languageId)
            ->select('phrases', 'records')
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_values(array_filter(array_map(
            static fn (array $row): ?PinnedResult => PinnedResult::fromRecord((string)$row['phrases'], (string)$row['records']),
            $rows,
        )));
    }

    /**
     * @param non-empty-list<int> $pageIds
     * @return int|null time of the next start or end of a pinned result
     */
    public function findNextChange(array $pageIds, int $languageId, int $now): ?int
    {
        $queryBuilder = $this->createQuery($pageIds, $languageId);
        $queryBuilder->getRestrictions()->removeByType(StartTimeRestriction::class)->removeByType(EndTimeRestriction::class);
        $times = $queryBuilder->select('starttime', 'endtime')->executeQuery()->fetchAllNumeric();
        $changes = array_filter(array_map(intval(...), array_merge(...$times)), static fn (int $time): bool => $time > $now);

        return $changes === [] ? null : min($changes);
    }

    /**
     * @param non-empty-list<int> $pageIds
     */
    private function createQuery(array $pageIds, int $languageId): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        return $queryBuilder
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
            );
    }
}
