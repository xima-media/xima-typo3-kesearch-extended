<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Statistics;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;

/**
 * Phrases that found nothing, from the search statistics of ke_search.
 *
 * ke_search stores a phrase on the first starting point of the plugin and its
 * words, a moment later, with the page of the plugin. The words are the only
 * link between a search and the page it was made on, matched by time and text,
 * so a search counts only if words of it were stored and all of them on the
 * given search pages. Only searches for the same words in the same seconds
 * cannot be told apart.
 *
 * @internal
 */
final readonly class ZeroResultPhraseRepository
{
    public const DISMISSED_TABLE = 'tx_ximatypo3kesearchextended_dismissed_phrase';
    private const WORD_TABLE = 'tx_kesearch_stat_word';
    private const SEARCH = FrequentPhraseQuery::ALIAS;
    private const MAX_PHRASES = 100;
    private const SECONDS_PER_DAY = 86400;

    public function __construct(
        private ConnectionPool $connectionPool,
        private FrequentPhraseQuery $frequentPhraseQuery,
        private Context $context,
        private IndexSchema $indexSchema,
    ) {
    }

    /**
     * @return list<int>
     */
    public function findStartingPoints(int $languageId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(FrequentPhraseQuery::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return array_map(intval(...), $queryBuilder
            ->select('pid')
            ->from(FrequentPhraseQuery::TABLE)
            ->where($queryBuilder->expr()->eq('language', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)))
            ->groupBy('pid')
            ->executeQuery()
            ->fetchFirstColumn());
    }

    /**
     * Pages of the plugins that searched the starting point without a result.
     *
     * @return list<int>
     */
    public function findSearchPages(int $startingPoint, int $languageId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::WORD_TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return array_map(intval(...), $queryBuilder
            ->select('pageid')
            ->from(self::WORD_TABLE)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($startingPoint, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('language', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('resultsfound', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->groupBy('pageid')
            ->executeQuery()
            ->fetchFirstColumn());
    }

    /**
     * A dismissed phrase stays hidden for $dismissDays. After that only
     * searches made after the dismissal count.
     *
     * @param list<int> $searchPages
     * @param string|null $phrase only this phrase, compared like the statistics group phrases
     * @param int|null $maxPhrases null for all
     * @return list<ZeroResultPhrase>
     */
    public function find(int $startingPoint, int $languageId, int $minDays, int $dismissDays, array $searchPages, ?string $phrase = null, ?int $maxPhrases = self::MAX_PHRASES): array
    {
        if ($searchPages === []) {
            return [];
        }

        $queryBuilder = $this->frequentPhraseQuery->create([$startingPoint], $languageId, $minDays);
        if ($phrase !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq(self::SEARCH . '.searchphrase', $queryBuilder->createNamedParameter($phrase)));
        }
        $rows = $queryBuilder
            ->andWhere(
                $queryBuilder->expr()->eq(self::SEARCH . '.hits', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                'NOT EXISTS (' . $this->createDismissalQuery($queryBuilder, $dismissDays) . ')',
                'EXISTS (' . $this->createWordQuery($queryBuilder, $searchPages, true) . ')',
                'NOT EXISTS (' . $this->createWordQuery($queryBuilder, $searchPages, false) . ')',
            )
            ->addOrderBy('searches', 'DESC')
            ->addOrderBy('last_search', 'DESC')
            ->setMaxResults($maxPhrases)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static fn (array $row): ZeroResultPhrase => new ZeroResultPhrase(
                (string)$row['searchphrase'],
                $startingPoint,
                (int)$row['searches'],
                (int)$row['days'],
                (int)$row['last_search'],
            ),
            $rows,
        );
    }

    /**
     * Searches with a selected filter do not count if they found nothing,
     * because the filter may be the reason.
     *
     * @param list<int> $startingPoints
     * @return list<int> starting points the phrase was searched on, empty if any search found something
     */
    public function findStartingPointsWithoutAnyResult(string $phrase, array $startingPoints, int $languageId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(FrequentPhraseQuery::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('pid', 'hits', 'tagsagainst')
            ->from(FrequentPhraseQuery::TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('language', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('searchphrase', $queryBuilder->createNamedParameter($phrase)),
            )
            ->groupBy('pid', 'hits', 'tagsagainst')
            ->executeQuery()
            ->fetchAllAssociative();
        $searchedStartingPoints = [];
        foreach ($rows as $row) {
            if ((int)$row['hits'] > 0) {
                return [];
            }
            if ((string)$row['tagsagainst'] === '') {
                $searchedStartingPoints[] = (int)$row['pid'];
            }
        }

        return $searchedStartingPoints;
    }

    public function dismiss(int $startingPoint, int $languageId, string $phrase): void
    {
        $this->connectionPool->getConnectionForTable(self::DISMISSED_TABLE)->insert(self::DISMISSED_TABLE, [
            'pid' => $startingPoint,
            'language' => $languageId,
            'searchphrase' => $phrase,
            'tstamp' => (int)$this->context->getPropertyFromAspect('date', 'timestamp'),
        ]);
    }

    /**
     * Matches dismissals that hide a search: one made less than $dismissDays
     * ago, or one made after the search.
     */
    private function createDismissalQuery(QueryBuilder $queryBuilder, int $dismissDays): string
    {
        $dismissalQueryBuilder = $this->connectionPool->getQueryBuilderForTable(self::DISMISSED_TABLE);
        $expr = $dismissalQueryBuilder->expr();
        $dismissedAfter = (int)$this->context->getPropertyFromAspect('date', 'timestamp') - $dismissDays * self::SECONDS_PER_DAY;

        return $dismissalQueryBuilder
            ->select('dismissal.uid')
            ->from(self::DISMISSED_TABLE, 'dismissal')
            ->where(
                $expr->eq('dismissal.pid', $queryBuilder->quoteIdentifier(self::SEARCH . '.pid')),
                $expr->eq('dismissal.language', $queryBuilder->quoteIdentifier(self::SEARCH . '.language')),
                $this->createPhraseComparison($queryBuilder),
                $expr->or(
                    $expr->gte('dismissal.tstamp', $queryBuilder->createNamedParameter($dismissedAfter, Connection::PARAM_INT)),
                    $expr->gte('dismissal.tstamp', $queryBuilder->quoteIdentifier(self::SEARCH . '.tstamp')),
                ),
            )
            ->getSQL();
    }

    /**
     * Compares in the collation of the statistics, so a dismissal hides every
     * spelling the report groups into one phrase. The table of ke_search can
     * use another collation than the dismissals.
     */
    private function createPhraseComparison(QueryBuilder $queryBuilder): string
    {
        $dismissedPhrase = $queryBuilder->quoteIdentifier('dismissal.searchphrase');
        $collation = $this->indexSchema->findCollation(FrequentPhraseQuery::TABLE, 'searchphrase');
        if ($collation !== null) {
            $dismissedPhrase = sprintf('CONVERT(%s USING %s) COLLATE %s', $dismissedPhrase, $collation['charset'], $collation['collation']);
        }

        return $dismissedPhrase . ' = ' . $queryBuilder->quoteIdentifier(self::SEARCH . '.searchphrase');
    }

    /**
     * @param list<int> $searchPages
     */
    private function createWordQuery(QueryBuilder $queryBuilder, array $searchPages, bool $onSearchPages): string
    {
        $wordQueryBuilder = $this->connectionPool->getQueryBuilderForTable(self::WORD_TABLE);
        $expr = $wordQueryBuilder->expr();
        $searchTstamp = $queryBuilder->quoteIdentifier(self::SEARCH . '.tstamp');
        $pages = $queryBuilder->createNamedParameter($searchPages, Connection::PARAM_INT_ARRAY);

        return $wordQueryBuilder
            ->select('word.uid')
            ->from(self::WORD_TABLE, 'word')
            ->where(
                $expr->eq('word.pid', $queryBuilder->quoteIdentifier(self::SEARCH . '.pid')),
                $expr->eq('word.language', $queryBuilder->quoteIdentifier(self::SEARCH . '.language')),
                $expr->eq('word.resultsfound', 0),
                $expr->gte('word.tstamp', $searchTstamp),
                $expr->lte('word.tstamp', $searchTstamp . ' + 1'),
                'LOCATE(' . $queryBuilder->quoteIdentifier('word.word') . ', ' . $queryBuilder->quoteIdentifier(self::SEARCH . '.searchphrase') . ') > 0',
                $onSearchPages ? $expr->in('word.pageid', $pages) : $expr->notIn('word.pageid', $pages),
            )
            ->getSQL();
    }
}
