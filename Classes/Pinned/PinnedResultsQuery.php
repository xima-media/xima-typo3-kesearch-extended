<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Lib\Db;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;
use Xima\XimaTypo3KesearchExtended\Query\KeywordMatch;

/**
 * Puts the pinned results of a search before all others, in every sorting. They
 * pass all conditions of the search except the one for the search words, so the
 * access rules and the selected filters apply to them, and the facets, which
 * reuse the WHERE, count them.
 *
 * @internal
 */
final class PinnedResultsQuery
{
    /**
     * Column of the result rows, greater than 0 for a pinned result.
     */
    public const COLUMN = 'tx_ximatypo3kesearchextended_pinned';

    private const TABLE = IndexSearch::TABLE;

    private bool $hasLoggedUnknownQuery = false;

    public function __construct(
        private readonly PinnedResults $pinnedResults,
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isExclusive(Db $db): bool
    {
        return $this->pinnedResults->isExclusive($db->searchContext);
    }

    /**
     * @param array<string, mixed> $queryParts
     * @param string $scoreExpression the score of ke_search
     * @param string $where the WHERE of ke_search, before other features changed it
     * @return array<string, mixed>
     */
    public function addTo(array $queryParts, Db $db, string $scoreExpression, string $where): array
    {
        $searchWord = $db->searchContext->getPiVars()['sword'] ?? '';
        if (!is_string($searchWord)) {
            return $queryParts;
        }
        if ($db->searchContext->getWordsAgainst() !== '') {
            $keywordMatch = KeywordMatch::sql($db, $scoreExpression, $this->connectionPool);
            $position = strpos($where, $keywordMatch);
            if ($position === false) {
                $this->logUnknownQuery();

                return $queryParts;
            }
            $where = substr_replace($where, '1=1', $position, strlen($keywordMatch));
        }
        $pinnedRows = $this->pinnedResults->findRowsForSearch(
            $searchWord,
            $db->searchContext,
            (int)$this->context->getPropertyFromAspect('language', 'id', 0),
            $where,
        );
        $isExclusive = $this->isExclusive($db);
        if ($pinnedRows === []) {
            return $isExclusive ? ['WHERE' => '1 = 0'] + $queryParts : $queryParts;
        }
        $pinned = array_map(min(...), $pinnedRows);
        $duplicates = array_diff(array_merge(...$pinnedRows), $pinned);

        // An OR with the pinned uids would keep MySQL from using the FULLTEXT index.
        $found = $isExclusive ? [] : array_map(intval(...), $this->connectionPool->getConnectionForTable(self::TABLE)
            ->executeQuery(sprintf('SELECT %1$s.uid FROM %1$s WHERE %2$s', self::TABLE, $queryParts['WHERE']))
            ->fetchFirstColumn());
        $missing = array_diff($pinned, $found);
        if ($missing !== []) {
            $queryParts['WHERE'] = sprintf('(%s) AND %s.uid IN (%s)', $where, self::TABLE, implode(',', [...array_diff($found, $duplicates), ...$missing]));
        } elseif ($duplicates !== []) {
            $queryParts['WHERE'] = sprintf('(%s) AND %s.uid NOT IN (%s)', $queryParts['WHERE'], self::TABLE, implode(',', $duplicates));
        }

        $pinnedPosition = sprintf('FIELD(%s.uid, %s)', self::TABLE, implode(',', array_reverse($pinned)));
        $queryParts['SELECT'] .= ', ' . $pinnedPosition . ' AS ' . self::COLUMN;
        if (trim((string)($queryParts['ORDERBY'] ?? '')) !== '') {
            $pinnedFirst = $this->isSearchForUids()
                ? array_map(static fn (int $uid): string => 'uid <>' . $uid, $pinned)
                : [self::COLUMN . ' desc'];
            $queryParts['ORDERBY'] = implode(', ', [...$pinnedFirst, $queryParts['ORDERBY']]);
        } else {
            // ke_search only sorts by column names, and SearchService::searchUids() drops the column added above. The
            // HAVING is literal SQL right before the ORDER BY, and the facet query does not use it.
            $having = trim((string)($queryParts['HAVING'] ?? ''));
            $queryParts['HAVING'] = sprintf('%s ORDER BY %s DESC, %s.uid', $having === '' ? '1=1' : $having, $pinnedPosition, self::TABLE);
        }

        return $queryParts;
    }

    /**
     * SearchService::searchUids() selects only the uid, so its sorting cannot use
     * the column of the pinned results. ke_search does not tell hooks which of its
     * methods runs. The uid does not suit the other searches: it is ambiguous if
     * another hook joins a table, and ke_search changes the case of a table name.
     */
    private function isSearchForUids(): bool
    {
        $calls = array_map(
            static fn (array $frame): string => ($frame['class'] ?? '') . '::' . $frame['function'],
            debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)
        );
        $queryPartsCall = array_search(Db::class . '::getQueryParts', $calls, true);

        return $queryPartsCall !== false && ($calls[$queryPartsCall + 1] ?? '') === Db::class . '::getSearchResultUids';
    }

    private function logUnknownQuery(): void
    {
        if ($this->hasLoggedUnknownQuery) {
            return;
        }
        $this->hasLoggedUnknownQuery = true;
        $this->logger->warning('The ke_search query has no known condition for the search words, pinned results are not added.');
    }
}
