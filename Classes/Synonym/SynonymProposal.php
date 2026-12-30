<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

/**
 * @internal
 */
final readonly class SynonymProposal
{
    /**
     * @param non-empty-list<string> $synonyms
     */
    public function __construct(
        public int $pageId,
        public int $languageId,
        public string $phrase,
        public array $synonyms,
        public string $model,
        public bool $withoutResults,
    ) {
    }
}
