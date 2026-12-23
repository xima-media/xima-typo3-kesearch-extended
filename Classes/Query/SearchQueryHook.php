<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Lib\Db;

/**
 * The only getQueryParts hook of this extension. It finds the score expression
 * of ke_search once and lets the score modifiers change it, so no feature has
 * to parse the SQL itself.
 *
 * Only the score in the SELECT changes: the facet query of ke_search reuses
 * FROM and WHERE, which therefore have to stay untouched.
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
        $position = $scoreExpression === null ? false : strpos($select, $scoreExpression . self::SCORE_ALIAS);
        if ($scoreExpression === null || $position === false) {
            $this->logUnknownQuery();

            return $queryParts;
        }

        $modifiedScoreExpression = $scoreExpression;
        foreach ($this->scoreModifiers as $scoreModifier) {
            $modifiedScoreExpression = $scoreModifier->modifyScore($modifiedScoreExpression, $searchwordQuoted);
        }
        $queryParts['SELECT'] = substr_replace($select, $modifiedScoreExpression, $position, strlen($scoreExpression));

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
