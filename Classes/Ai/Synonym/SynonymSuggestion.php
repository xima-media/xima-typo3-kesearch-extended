<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Synonym;

/**
 * @internal
 */
final readonly class SynonymSuggestion
{
    /**
     * @param list<string> $synonyms empty if the model knows none
     */
    public function __construct(
        public array $synonyms,
        public string $model,
    ) {
    }
}
