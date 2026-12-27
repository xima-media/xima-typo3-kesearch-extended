<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Synonym;

interface SynonymSuggesterInterface
{
    public function isAvailable(): bool;

    /**
     * @param string $languageCode ISO 639 code of the language the phrase was searched in
     * @throws SynonymSuggestionFailedException
     */
    public function suggest(string $phrase, string $languageCode): SynonymSuggestion;
}
