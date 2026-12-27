<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Synonym;

final class UnavailableSynonymSuggester implements SynonymSuggesterInterface
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function suggest(string $phrase, string $languageCode): SynonymSuggestion
    {
        throw new SynonymSuggestionFailedException(
            'Synonym proposals need the extension b13/aim, install it with "composer require b13/aim".',
            1798380001,
        );
    }
}
