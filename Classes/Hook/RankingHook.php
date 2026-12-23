<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Hook;

use Tpwd\KeSearch\Lib\Db;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Weights the relevance score of each result with the ranking factor stored on
 * its index row.
 */
final class RankingHook
{
    /**
     * @param list<string> $additionalFields
     */
    public function registerAdditionalFields(array &$additionalFields): void
    {
        $additionalFields[] = RankingField::FACTOR;
    }

    /**
     * Wraps ke_search's own score expression instead of rebuilding it, so the
     * weighting follows any change to that formula and "score" stays the name
     * every sorting setting refers to.
     *
     * @param array<string, mixed> $queryParts
     * @return array<string, mixed>
     */
    public function getQueryParts(array $queryParts, Db $db, string $searchwordQuoted): array
    {
        $queryParts['SELECT'] = preg_replace(
            '/, (MATCH .+) AS score$/s',
            ', ($1) * tx_kesearch_index.' . RankingField::FACTOR . ' AS score',
            (string)$queryParts['SELECT'],
            1
        );

        return $queryParts;
    }
}
