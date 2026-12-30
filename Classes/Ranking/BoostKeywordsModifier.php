<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface;

/**
 * Adds the relevance of the search word within the keywords of a result to its
 * score, the same way ke_search adds the relevance within the title. It runs
 * before the ranking factor, which then weights the boosted score.
 *
 * @internal
 */
final readonly class BoostKeywordsModifier implements ScoreModifierInterface
{
    public function __construct(
        private FeatureSettings $featureSettings,
        private IndexSchema $indexSchema,
    ) {
    }

    public function modifyScore(string $scoreExpression, string $searchwordQuoted): string
    {
        if (!$this->featureSettings->isBoostKeywordsEnabled() || !$this->indexSchema->hasKeywordsIndex()) {
            return $scoreExpression;
        }

        return '(' . $scoreExpression . ') + '
            . sprintf('%F', $this->featureSettings->getBoostKeywordsWeight())
            . ' * MATCH (tx_kesearch_index.' . RankingField::KEYWORDS . ') AGAINST (' . $searchwordQuoted . ')';
    }

    public static function getDefaultPriority(): int
    {
        return 200;
    }
}
