<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use Xima\XimaTypo3KesearchExtended\Synonym\SynonymExpander;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;

/**
 * Compares a search with phrases, regardless of case, whitespace, quotes and
 * the operators "+" and "*".
 *
 * @internal
 */
final readonly class PhraseMatcher
{
    private string $search;

    /** @var list<list<string>> for every word of the search the normalized terms it stands for */
    private array $alternatives;

    /**
     * @param list<SynonymGroup> $synonymGroups
     */
    public function __construct(string $searchWord, array $synonymGroups)
    {
        $this->search = $this->normalize($searchWord);
        // A search that excludes a word is not a search for the phrase without it.
        $excludesWord = preg_match('/(?<!\S)-[^\s-]/u', $searchWord) === 1;
        $this->alternatives = $synonymGroups === [] || $excludesWord ? [] : array_map(
            fn (array $terms): array => array_map($this->normalize(...), $terms),
            (new SynonymExpander($synonymGroups))->findAlternatives($this->search),
        );
    }

    /**
     * @param list<string> $phrases
     */
    public function isOneOf(array $phrases): bool
    {
        return $this->search !== '' && in_array($this->search, array_map($this->normalize(...), $phrases), true);
    }

    /**
     * Whether terms of the search can be replaced with synonyms so that it
     * becomes one of the phrases.
     *
     * @param list<string> $phrases
     */
    public function isSynonymOfOneOf(array $phrases): bool
    {
        if ($this->alternatives === []) {
            return false;
        }
        foreach ($phrases as $phrase) {
            if ($this->consistsOf($this->normalize($phrase) . ' ', $this->alternatives)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $phrase every word followed by a space
     * @param list<list<string>> $alternatives
     */
    private function consistsOf(string $phrase, array $alternatives): bool
    {
        if ($alternatives === []) {
            return $phrase === '';
        }
        foreach (array_shift($alternatives) as $term) {
            if (str_starts_with($phrase, $term . ' ') && $this->consistsOf(substr($phrase, strlen($term) + 1), $alternatives)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        $text = (string)preg_replace('/(?<![^\s"])\+(?=\S)|(?<=\S)\*(?![^\s"])/u', '', mb_strtolower($text));
        $text = str_replace('"', ' ', $text);

        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
