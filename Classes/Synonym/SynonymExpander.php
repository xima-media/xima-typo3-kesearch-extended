<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

use Tpwd\KeSearch\Lib\Searchphrase;
use Tpwd\KeSearch\Utility\AdditionalWordCharactersUtility;
use Tpwd\KeSearch\Utility\SearchPhraseUtility;

/**
 * Rebuilds the MySQL search phrases of ke_search with synonym groups.
 *
 * The search word is read as typed, because ke_search has already removed words
 * below the minimum length from its phrases, and abbreviations are often that
 * short. Words without a group are processed by ke_search itself, one at a time,
 * so they end up exactly as without synonyms.
 *
 * @internal
 */
final readonly class SynonymExpander
{
    /** The tokenizer of Searchphrase::explodeSearchPhrase(). */
    private const TOKEN_PATTERN = '/([+\-~<>])?".*?"|[^ ]+/';

    /** Characters ke_search trims from the words of the score phrase. */
    private const SCORE_TRIM_CHARACTERS = '\~+-*|"';

    /** @var array<string, list<SynonymGroup>> groups by the normalized words of a trigger term */
    private array $groupsByTriggerTerm;

    private int $maximumTermWordCount;

    /**
     * @param list<SynonymGroup> $groups
     */
    public function __construct(array $groups)
    {
        $groupsByTriggerTerm = [];
        $maximumTermWordCount = 0;
        foreach ($groups as $group) {
            foreach ($group->getTriggerTerms() as $term) {
                $words = $this->normalizeWords($term);
                $groupsByTriggerTerm[implode(' ', $words)][] = $group;
                $maximumTermWordCount = max($maximumTermWordCount, count($words));
            }
        }
        $this->groupsByTriggerTerm = $groupsByTriggerTerm;
        $this->maximumTermWordCount = $maximumTermWordCount;
    }

    public function expand(string $typedSearchWord, Searchphrase $searchphrase): ?ExpandedSearchWords
    {
        preg_match_all(self::TOKEN_PATTERN, $typedSearchWord, $matches);
        $segments = $this->segment($matches[0]);
        if (array_filter($segments, is_array(...)) === []) {
            return null;
        }

        $searchContext = $searchphrase->getSearchContext();
        $extConf = $searchContext->getExtConf();
        // Recomputed below: an expanded abbreviation is no longer too short.
        $searchContext->setHasTooShortWords(false);

        $wordsAgainst = [];
        $scoreAgainst = [];
        foreach ($segments as $segment) {
            if (is_string($segment)) {
                array_push($wordsAgainst, ...$searchphrase->explodeSearchPhrase($segment, true));
                foreach ($searchphrase->explodeSearchPhrase($segment) as $word) {
                    $word = trim($word, self::SCORE_TRIM_CHARACTERS);
                    if ($word !== '') {
                        $scoreAgainst[] = $word;
                    }
                }
                continue;
            }

            ['operator' => $operator, 'terms' => $terms] = $segment;
            $booleanTerms = array_filter(array_map(static fn (string $term): ?string => self::toBooleanTerm($term, $extConf), $terms));
            if ($booleanTerms === []) {
                $searchContext->setHasTooShortWords(true);
                continue;
            }
            if ($operator === '' && ($extConf['enableExplicitAnd'] ?? false)) {
                $operator = '+';
            }
            $wordsAgainst[] = $operator . '(' . implode(' ', $booleanTerms) . ')';
            foreach ($terms as $term) {
                $scoreAgainst[] = str_replace('"', '', $term);
            }
        }

        $typedWords = array_values(array_filter(
            array_map(static fn (string $token): string => trim($token, self::SCORE_TRIM_CHARACTERS), $matches[0]),
            static fn (string $word): bool => $word !== ''
        ));

        return new ExpandedSearchWords(implode(' ', $wordsAgainst), implode(' ', $scoreAgainst), $typedWords);
    }

    /**
     * @return list<list<string>> for every word or term of the search the terms that find it, itself included
     */
    public function findAlternatives(string $typedSearchWord): array
    {
        preg_match_all(self::TOKEN_PATTERN, $typedSearchWord, $matches);

        return array_map(
            static fn (string|array $segment): array => is_string($segment) ? [$segment] : $segment['terms'],
            $this->segment($matches[0]),
        );
    }

    /**
     * Splits the tokens into ke_search tokens and synonym groups. A group can
     * match a quoted phrase or a run of unquoted words; the longest term wins.
     *
     * @param list<string> $tokens
     * @return list<string|array{operator: string, terms: list<string>}>
     */
    private function segment(array $tokens): array
    {
        $segments = [];
        for ($position = 0, $count = count($tokens); $position < $count;) {
            [$groups, $length] = $this->findGroupsAt($tokens, $position);
            if ($groups === []) {
                $segments[] = $tokens[$position++];
                continue;
            }

            $terms = [];
            foreach ($groups as $group) {
                foreach ($group->terms as $term) {
                    $terms[mb_strtolower($term)] ??= $term;
                }
            }
            $operator = in_array($tokens[$position][0], ['+', '-'], true) ? $tokens[$position][0] : '';
            $segments[] = ['operator' => $operator, 'terms' => array_values($terms)];
            $position += $length;
        }

        return $segments;
    }

    /**
     * @param list<string> $tokens
     * @return array{list<SynonymGroup>, int}
     */
    private function findGroupsAt(array $tokens, int $position): array
    {
        if (SearchPhraseUtility::isPhrase($tokens[$position])) {
            return [$this->groupsByTriggerTerm[implode(' ', $this->normalizeWords($tokens[$position]))] ?? [], 1];
        }

        $words = [];
        $maximumLength = min($this->maximumTermWordCount, count($tokens) - $position);
        for ($length = 1; $length <= $maximumLength; $length++) {
            $token = $tokens[$position + $length - 1];
            $tokenWords = $this->normalizeWords($token);
            if ($tokenWords === [] || ($length > 1 && (SearchPhraseUtility::isPhrase($token) || SearchPhraseUtility::hasLeadingPlusOrMinus($token)))) {
                break;
            }
            $words[] = $tokenWords[0];
        }

        for ($length = count($words); $length > 0; $length--) {
            $groups = $this->groupsByTriggerTerm[implode(' ', array_slice($words, 0, $length))] ?? [];
            if ($groups !== []) {
                return [$groups, $length];
            }
        }

        return [[], 1];
    }

    /**
     * @return list<string>
     */
    private function normalizeWords(string $text): array
    {
        $words = [];
        foreach (preg_split('/\s+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $word = trim($word, '+-~<>*"|\\');
            if ($word !== '') {
                $words[] = $word;
            }
        }

        return $words;
    }

    /**
     * A single word gets the wildcard of ke_search, any other term is searched
     * as a phrase, so its characters cannot act as boolean operators.
     *
     * @param array<string, mixed> $extConf
     * @return string|null null if ke_search does not search for the term
     */
    public static function toBooleanTerm(string $term, array $extConf): ?string
    {
        $term = AdditionalWordCharactersUtility::replaceAdditionalWordCharacters($term);
        if (preg_match('/^[\p{L}\p{N}_]+$/u', $term) !== 1) {
            $phrase = trim((string)preg_replace('/["\s]+/u', ' ', $term));

            return $phrase === '' ? null : '"' . $phrase . '"';
        }
        if (mb_strlen($term) < (int)$extConf['searchWordLength']) {
            return null;
        }

        return ($extConf['enablePartSearch'] ?? true) ? $term . '*' : $term;
    }
}
