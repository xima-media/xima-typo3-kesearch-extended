<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Changes the relevance score of ke_search. Modifiers with a higher priority
 * run first, each one receives the expression returned by the one before.
 */
#[AutoconfigureTag(self::TAG)]
interface ScoreModifierInterface
{
    public const TAG = 'kesearch_extended.score_modifier';

    /**
     * Returns a SQL expression that wraps $scoreExpression. It may only use
     * columns of tx_kesearch_index, because the query has no joins.
     */
    public function modifyScore(string $scoreExpression, string $searchwordQuoted): string;

    public static function getDefaultPriority(): int;
}
