<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Hook;

use Xima\XimaTypo3KesearchExtended\Ranking\FilePageRankings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Stores the ranking factor and the keywords with each index row, so the score
 * can use them.
 *
 * @internal
 */
final readonly class RankingHook
{
    public function __construct(
        private FilePageRankings $filePageRankings,
    ) {
    }

    /**
     * ke_search calls this once at the start of every indexing run.
     *

     * @param list<string> $additionalFields
     */
    public function registerAdditionalFields(array &$additionalFields): void
    {
        $this->filePageRankings->read();
        $additionalFields[] = RankingField::FACTOR;
        $additionalFields[] = RankingField::KEYWORDS;
    }
}
