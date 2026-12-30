<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Replaces the words of a search phrase that are not in the vocabulary with
 * the closest word that is.
 *
 * Closest means the fewest inserted, deleted, replaced or swapped letters: one
 * for words up to five letters, two for longer ones. Among equally close words
 * the one found in more records wins.
 *
 * @internal
 */
final readonly class SpellingCorrector
{
    private const SHORT_WORD_LENGTH = 5;

    /**
     * Every word costs a database query and a comparison with all its candidates.
     */
    private const MAX_WORDS = 10;

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
        private Vocabulary $vocabulary,
    ) {
    }

    /**
     * @param list<int> $pageIds
     * @return string|null The corrected phrase, or null if no word changed or the phrase is too long
     */
    public function correct(string $searchPhrase, array $pageIds, int $languageId): ?string
    {
        if ($pageIds === [] || preg_match_all(Vocabulary::WORD_PATTERN, $searchPhrase) > self::MAX_WORDS) {
            return null;
        }
        $minWordLength = $this->vocabulary->getMinWordLength();
        $changed = false;
        $correctedPhrase = preg_replace_callback(
            Vocabulary::WORD_PATTERN,
            function (array $match) use ($pageIds, $languageId, $minWordLength, &$changed): string {
                $word = mb_strtolower($match[0]);
                if (mb_strlen($word) < $minWordLength || mb_strlen($word) > Vocabulary::MAX_WORD_LENGTH) {
                    return $match[0];
                }
                $closestWord = $this->findClosestWord($word, $pageIds, $languageId);
                if ($closestWord === null || $closestWord === $word) {
                    return $match[0];
                }
                $changed = true;

                return $this->applyCase($closestWord, $match[0]);
            },
            $searchPhrase,
        );

        return $changed ? $correctedPhrase : null;
    }

    /**
     * @param list<int> $pageIds
     */
    private function findClosestWord(string $word, array $pageIds, int $languageId): ?string
    {
        $maxDistance = mb_strlen($word) <= self::SHORT_WORD_LENGTH ? 1 : 2;
        $closestWord = null;
        $closestDistance = 0;
        $closestRecords = 0;
        foreach ($this->findCandidates($word, $maxDistance, $pageIds, $languageId) as $candidate => $records) {
            $candidate = (string)$candidate;
            if ($candidate === $word) {
                return $word;
            }
            if ($this->levenshtein($word, $candidate) > 2 * $maxDistance) {
                continue;
            }
            $distance = $this->distance($word, $candidate);
            if ($distance > $maxDistance) {
                continue;
            }
            if ($closestWord === null || $distance < $closestDistance || ($distance === $closestDistance && $records > $closestRecords)) {
                $closestWord = $candidate;
                $closestDistance = $distance;
                $closestRecords = $records;
            }
        }

        return $closestWord;
    }

    /**
     * Only words starting with the first or the second letter of the word are
     * candidates, which an index can find quickly. A wrong first letter is
     * therefore not corrected, a swapped first and second letter is.
     *
     * Sums up the records in PHP, because the collation of the database may
     * treat words with and without accents as equal.
     *
     * @param list<int> $pageIds
     * @return array<string, int> Number of records per word, sorted by word
     */
    private function findCandidates(string $word, int $maxDistance, array $pageIds, int $languageId): array
    {
        $length = mb_strlen($word);
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(Vocabulary::TABLE);
        $rows = $queryBuilder
            ->select('word', 'records')
            ->from(Vocabulary::TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('language', $queryBuilder->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->like('word', $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards(mb_substr($word, 0, 1)) . '%')),
                    $queryBuilder->expr()->like('word', $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards(mb_substr($word, 1, 1)) . '%')),
                ),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('endtime', 0),
                    $queryBuilder->expr()->gt('endtime', $queryBuilder->createNamedParameter((int)$this->context->getPropertyFromAspect('date', 'accessTime'), Connection::PARAM_INT)),
                ),
                'CHAR_LENGTH(' . $queryBuilder->quoteIdentifier('word') . ') BETWEEN '
                    . $queryBuilder->createNamedParameter($length - $maxDistance, Connection::PARAM_INT) . ' AND '
                    . $queryBuilder->createNamedParameter($length + $maxDistance, Connection::PARAM_INT),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $candidates = [];
        foreach ($rows as $row) {
            $candidate = (string)$row['word'];
            $candidates[$candidate] = ($candidates[$candidate] ?? 0) + (int)$row['records'];
        }
        ksort($candidates, SORT_STRING);

        return $candidates;
    }

    /**
     * Fast lower bound for the distance below: a swap counts as two changes
     * here. levenshtein() works on bytes, so the words are converted to one
     * byte per letter first. Letters without such a byte become the same
     * character, which can only make the bound lower.
     */
    private function levenshtein(string $word, string $otherWord): int
    {
        return levenshtein(mb_convert_encoding($word, 'ISO-8859-1', 'UTF-8'), mb_convert_encoding($otherWord, 'ISO-8859-1', 'UTF-8'));
    }

    /**
     * Number of inserted, deleted or replaced letters, where swapping two
     * neighbouring letters counts as one.
     */
    private function distance(string $word, string $otherWord): int
    {
        $letters = mb_str_split($word);
        $otherLetters = mb_str_split($otherWord);
        $distances = [];
        for ($i = 0; $i <= count($letters); $i++) {
            for ($j = 0; $j <= count($otherLetters); $j++) {
                if ($i === 0 || $j === 0) {
                    $distances[$i][$j] = $i + $j;
                    continue;
                }
                $replaced = $letters[$i - 1] === $otherLetters[$j - 1] ? 0 : 1;
                $distances[$i][$j] = min($distances[$i - 1][$j] + 1, $distances[$i][$j - 1] + 1, $distances[$i - 1][$j - 1] + $replaced);
                if ($i > 1 && $j > 1 && $letters[$i - 1] === $otherLetters[$j - 2] && $letters[$i - 2] === $otherLetters[$j - 1]) {
                    $distances[$i][$j] = min($distances[$i][$j], $distances[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $distances[count($letters)][count($otherLetters)];
    }

    private function applyCase(string $word, string $typedWord): string
    {
        if (mb_strlen($typedWord) > 1 && mb_strtoupper($typedWord) === $typedWord) {
            return mb_strtoupper($word);
        }
        $firstLetter = mb_substr($typedWord, 0, 1);
        if (mb_strtoupper($firstLetter) === $firstLetter) {
            return mb_strtoupper(mb_substr($word, 0, 1)) . mb_substr($word, 1);
        }

        return $word;
    }
}
