<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface;

/**
 * Weights the relevance score of each result with the ranking factor stored on
 * its index row.
 */
final class RankingFactorModifier implements ScoreModifierInterface
{
    public function modifyScore(string $scoreExpression, string $searchwordQuoted): string
    {
        return '(' . $scoreExpression . ') * tx_kesearch_index.' . RankingField::FACTOR;
    }

    public static function getDefaultPriority(): int
    {
        return 100;
    }
}
