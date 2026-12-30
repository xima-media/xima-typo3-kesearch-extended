<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Synonym;

/**
 * @internal
 */
final class UnavailableSynonymSuggester implements SynonymSuggesterInterface
{
    private const REASON = 'Synonym proposals need the extension b13/aim, install it with "composer require b13/aim".';

    public function findUnavailabilityReason(): string
    {
        return self::REASON;
    }

    public function suggest(string $phrase, string $languageCode): SynonymSuggestion
    {
        throw new SynonymSuggestionFailedException(self::REASON, 1798380001);
    }
}
