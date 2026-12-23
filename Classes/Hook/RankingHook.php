<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Hook;

use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Loads the ranking factor with each index row, so the score can use it.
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
}
