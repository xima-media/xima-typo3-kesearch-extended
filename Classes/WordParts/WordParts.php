<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\WordParts;

/**
 * FULLTEXT only finds words by their beginning. Storing the end of every word
 * as a word of its own lets "burg" find "Hamburg".
 */
final class WordParts
{
    /**
     * Column on tx_kesearch_index. While word parts are on, the search finds
     * results by this column alone, so it holds the matched texts too.
     */
    public const COLUMN = 'tx_ximatypo3kesearchextended_wordparts';

    /**
     * The default minimum length of the search words of ke_search and of
     * the FULLTEXT words of MySQL.
     */
    public const MINIMUM_LENGTH = 4;

    /**
     * Returns the texts as they are, so everything they find is still found,
     * followed by every word ending of at least the minimum length.
     */
    public static function build(string ...$texts): string
    {
        $text = trim(implode(' ', array_filter(array_map(trim(...), $texts), static fn (string $text): bool => $text !== '')));
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $matches);

        $parts = [];
        foreach (array_unique($matches[0]) as $word) {
            $length = mb_strlen($word);
            for ($start = 1; $length - $start >= self::MINIMUM_LENGTH; $start++) {
                $parts[mb_substr($word, $start)] = true;
            }
        }

        return trim($text . ' ' . implode(' ', array_keys($parts)));
    }
}
