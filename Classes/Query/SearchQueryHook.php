<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Lib\Db;
use Xima\XimaTypo3KesearchExtended\Ai\Hybrid\HybridResults;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultsQuery;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtection;
use Xima\XimaTypo3KesearchExtended\WordParts\WordPartsQuery;

/**
 * The only getQueryParts hook of this extension. It finds the score expression
 * of ke_search once and lets the score modifiers change it, so no feature has
 * to parse the SQL itself.
 *
 * Score modifiers only change the score in the SELECT, because the facet query
 * of ke_search reuses FROM and WHERE. The hybrid results, the word parts and the
 * pinned results change the WHERE on purpose, so the facets count their results
 * too. The word parts come after the hybrid results, which look for the WHERE of
 * ke_search, and the pinned results last, because they come before all others.
 *
 * @internal
 */
final class SearchQueryHook
{
    private const SCORE_ALIAS = ' AS score';

    private bool $hasLoggedUnknownQuery = false;

    /**
     * @param iterable<ScoreModifierInterface> $scoreModifiers
     */
    public function __construct(
        private readonly iterable $scoreModifiers,
        private readonly LoggerInterface $logger,
        private readonly ?HybridResults $hybridResults = null,
        private readonly ?WordPartsQuery $wordPartsQuery = null,
        private readonly ?PinnedResultsQuery $pinnedResultsQuery = null,
        private readonly ?PageProtection $pageProtection = null,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParts
     * @return array<string, mixed>
     */
    public function getQueryParts(array $queryParts, Db $db, string $searchwordQuoted): array
    {
        if ($db->searchContext->getRequest()?->getAttribute(IndexSearch::REQUIRE_SEARCH_WORD) === true
            && trim($db->searchContext->getWordsAgainst()) === ''
        ) {
            $queryParts['WHERE'] = '1 = 0';

            return $queryParts;
        }

        return $this->modifyQueryParts($this->restrictRecords($queryParts, $db), $db, $searchwordQuoted);
    }

    /**
     * @param array<string, mixed> $queryParts
     * @return array<string, mixed>
     */
    private function modifyQueryParts(array $queryParts, Db $db, string $searchwordQuoted): array
    {
        // Same condition as Db::getFields(), which only adds a score for a search word.
        if (!(bool)$db->searchContext->getSword()) {
            return $queryParts;
        }

        $select = (string)($queryParts['SELECT'] ?? '');
        $scoreExpression = $this->findScoreExpression($db->getFields($searchwordQuoted));
        $scoreColumnPattern = '/' . preg_quote($scoreExpression . self::SCORE_ALIAS, '/') . '\b/';
        if ($scoreExpression === null || preg_match($scoreColumnPattern, $select, $match, PREG_OFFSET_CAPTURE) !== 1) {
            $this->logUnknownQuery();

            return $queryParts;
        }

        $modifiedScoreExpression = $scoreExpression;
        foreach ($this->scoreModifiers as $scoreModifier) {
            $modifiedScoreExpression = $scoreModifier->modifyScore($modifiedScoreExpression, $searchwordQuoted);
        }
        $where = (string)($queryParts['WHERE'] ?? '');
        $modifiedScoreExpression = $this->wordPartsQuery?->rankBeginningMatchesFirst($modifiedScoreExpression, $db, $scoreExpression, $where) ?? $modifiedScoreExpression;
        $queryParts['SELECT'] = substr_replace($select, $modifiedScoreExpression, $match[0][1], strlen($scoreExpression));

        if ($this->pinnedResultsQuery?->isExclusive($db) === true) {
            return $this->pinnedResultsQuery->addTo($queryParts, $db, $scoreExpression, $where);
        }

        $queryParts = $this->hybridResults?->addTo($queryParts, $db, $scoreExpression, $modifiedScoreExpression) ?? $queryParts;

        $queryParts = $this->wordPartsQuery?->findMatchesInsideWords($queryParts, $db, $scoreExpression, $where) ?? $queryParts;

        return $this->pinnedResultsQuery?->addTo($queryParts, $db, $scoreExpression, $where) ?? $queryParts;
    }

    /**
     * Searches of this extension can ask for records of certain types or without
     * restricted content, see IndexSearch. The conditions come first, so the
     * hybrid and pinned results are chosen only from these records.
     *
     * @param array<string, mixed> $queryParts
     * @return array<string, mixed>
     */
    private function restrictRecords(array $queryParts, Db $db): array
    {
        $request = $db->searchContext->getRequest();
        $conditions = [];
        $recordType = $request?->getAttribute(IndexSearch::RECORD_TYPE);
        if (is_string($recordType)) {
            $conditions[] = 'type = ' . Db::getQueryBuilder(IndexSearch::TABLE)->quote($recordType);
        }
        $baseTypes = $request?->getAttribute(IndexSearch::BASE_TYPES);
        if (is_array($baseTypes)) {
            // The live access check of the answers knows the exact types only, so the case has to match.
            $conditions[] = sprintf(
                "FIND_IN_SET(CAST(SUBSTRING_INDEX(type, ':', 1) AS BINARY), %s) > 0",
                Db::getQueryBuilder(IndexSearch::TABLE)->quote(implode(',', $baseTypes)),
            );
        }
        if ($this->pageProtection instanceof PageProtection && $request?->getAttribute(IndexSearch::WITHOUT_RESTRICTED_CONTENT) === true) {
            $conditions[] = PageProtection::condition($this->pageProtection->read());
        }
        if ($conditions !== []) {
            $queryParts['WHERE'] = '(' . (string)($queryParts['WHERE'] ?? '') . ') AND ' . implode(' AND ', $conditions);
        }

        return $queryParts;
    }

    /**
     * @param string $fields the SELECT of ke_search, "<columns>, <score expression> AS score"
     */
    private function findScoreExpression(string $fields): ?string
    {
        $start = strpos($fields, ', ');
        if ($start === false || !str_ends_with($fields, self::SCORE_ALIAS)) {
            return null;
        }

        return substr($fields, $start + 2, -strlen(self::SCORE_ALIAS));
    }

    private function logUnknownQuery(): void
    {
        if ($this->hasLoggedUnknownQuery) {
            return;
        }
        $this->hasLoggedUnknownQuery = true;
        $this->logger->warning('The ke_search query has an unknown structure, the score is not modified.');
    }
}
