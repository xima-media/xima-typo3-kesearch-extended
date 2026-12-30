<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface;

/**
 * Weights the relevance score of each result with the ranking factor stored on
 * its index row.
 *
 * @internal
 */
final readonly class RankingFactorModifier implements ScoreModifierInterface
{
    public function __construct(
        private FeatureSettings $featureSettings,
    ) {
    }

    public function modifyScore(string $scoreExpression, string $searchwordQuoted): string
    {
        if (!$this->featureSettings->isRankingFactorEnabled()) {
            return $scoreExpression;
        }

        return '(' . $scoreExpression . ') * tx_kesearch_index.' . RankingField::FACTOR;
    }

    public static function getDefaultPriority(): int
    {
        return 100;
    }
}
