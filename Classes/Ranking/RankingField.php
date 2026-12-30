<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

/**
 * @internal
 */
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

    /**
     * Column on tx_kesearch_index with the keywords of the indexed page or news.
     */
    public const KEYWORDS = 'tx_ximatypo3kesearchextended_keywords';

    /**
     * @return string why a configuration file cannot set the factor, empty if it can
     */
    public static function validate(mixed $factor, string $table): string
    {
        $range = $GLOBALS['TCA'][$table]['columns'][self::FACTOR]['config']['range'];
        $isValid = (is_int($factor) || is_float($factor)) && $factor >= $range['lower'] && $factor <= $range['upper'];

        return $isValid ? '' : 'Expected a number from ' . $range['lower'] . ' to ' . $range['upper'] . '.';
    }
}
