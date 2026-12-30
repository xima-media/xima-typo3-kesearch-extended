<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

/**
 * The phrases of ke_search that select (boolean mode) and score (natural
 * language mode) the results.
 *
 * @internal
 */
final readonly class ExpandedSearchWords
{
    /**
     * @param list<string> $typedWords every typed word, including those below the minimum length
     */
    public function __construct(
        public string $wordsAgainst,
        public string $scoreAgainst,
        public array $typedWords,
    ) {
    }
}
