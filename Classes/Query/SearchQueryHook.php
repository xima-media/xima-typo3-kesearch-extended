<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Lib\Db;
use Xima\XimaTypo3KesearchExtended\Ai\Hybrid\HybridResults;

/**
 * The only getQueryParts hook of this extension. It finds the score expression
 * of ke_search once and lets the score modifiers change it, so no feature has
 * to parse the SQL itself.
 *
 * Score modifiers only change the score in the SELECT, because the facet query
 * of ke_search reuses FROM and WHERE. The last step, the hybrid results,
 * changes the WHERE on purpose, so the facets count its results too.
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
    ) {
    }

    /**
     * @param array<string, mixed> $queryParts
     * @return array<string, mixed>
     */
    public function getQueryParts(array $queryParts, Db $db, string $searchwordQuoted): array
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
        $queryParts['SELECT'] = substr_replace($select, $modifiedScoreExpression, $match[0][1], strlen($scoreExpression));

        return $this->hybridResults?->addTo($queryParts, $db, $scoreExpression, $modifiedScoreExpression) ?? $queryParts;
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
