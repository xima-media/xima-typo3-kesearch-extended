<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Synonym;

/**
 * @internal
 */
interface SynonymSuggesterInterface
{
    /**
     * @return string|null what is missing to ask a provider, null if nothing is
     */
    public function findUnavailabilityReason(): ?string;

    /**
     * @param string $languageCode ISO 639 code of the language the phrase was searched in
     * @throws SynonymSuggestionFailedException
     */
    public function suggest(string $phrase, string $languageCode): SynonymSuggestion;
}
