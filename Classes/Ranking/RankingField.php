<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

final class RankingField
{
    /**
     * Column on pages, tx_kesearch_indexerconfig and tx_kesearch_index.
     */
    public const FACTOR = 'tx_ximatypo3kesearchextended_ranking';

    /**
     * Column on tx_kesearch_indexerconfig.
     */
    public const APPLY_TO_FILES = 'tx_ximatypo3kesearchextended_ranking_files';

    public const NEUTRAL = '1.00';
}
