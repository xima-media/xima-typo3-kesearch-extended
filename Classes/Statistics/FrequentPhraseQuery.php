<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Statistics;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Groups the search statistics of ke_search by phrase and keeps the phrases
 * searched on several days.
 *
 * Search phrases can contain personal data. ke_search logs every result page
 * as a search, so counting rows would let a single visitor reach the minimum
 * by paging. The first and the last search also have to be a day apart, or
 * one visit around midnight would count twice.
 *
 * @internal
 */
final readonly class FrequentPhraseQuery
{
    public const TABLE = 'tx_kesearch_stat_search';
    public const ALIAS = 'search';
    private const SECONDS_PER_DAY = 86400;
    private const LOWEST_MIN_DAYS = 2;

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * Selects `searchphrase`, the number of `days`, `searches` and the
     * `last_search`. Conditions on single searches can be added to the WHERE
     * with the table alias.
     *
     * @param list<int> $startingPoints
     */
    public function create(array $startingPoints, int $languageId, int $minDays): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $tstamp = $queryBuilder->quoteIdentifier(self::ALIAS . '.tstamp');

        return $queryBuilder
            ->select(self::ALIAS . '.searchphrase')
            ->addSelectLiteral(
                'COUNT(DISTINCT FLOOR(' . $tstamp . ' / ' . self::SECONDS_PER_DAY . ')) AS days',
                'COUNT(*) AS searches',
                'MAX(' . $tstamp . ') AS last_search',
            )
            ->from(self::TABLE, self::ALIAS)
            ->where(
                $queryBuilder->expr()->in(self::ALIAS . '.pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq(self::ALIAS . '.language', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->groupBy(self::ALIAS . '.searchphrase')
            ->having(
                $queryBuilder->expr()->gte('days', $queryBuilder->createNamedParameter(max(self::LOWEST_MIN_DAYS, $minDays), Connection::PARAM_INT)),
                'MAX(' . $tstamp . ') - MIN(' . $tstamp . ') >= ' . self::SECONDS_PER_DAY,
            )
            ->orderBy('days', 'DESC');
    }
}
