<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Feature switches of the site set, read from the site of the current request.
 *
 * The defaults match the set and apply wherever there is no site, for example
 * on the command line, or the site has no value for a setting.
 *
 * @internal
 */
final class FeatureSettings
{
    public const RANKING_FACTOR = 'kesearchExtended.rankingFactor.enabled';
    public const SYNONYMS = 'kesearchExtended.synonyms.enabled';
    public const SYNONYMS_ZERO_RESULT_PROPOSALS = 'kesearchExtended.synonyms.zeroResultProposals';
    public const PINNED_RESULTS = 'kesearchExtended.pinnedResults.enabled';
    public const BOOST_KEYWORDS = 'kesearchExtended.boostKeywords.enabled';
    public const BOOST_KEYWORDS_WEIGHT = 'kesearchExtended.boostKeywords.weight';
    public const FRESHNESS_TYPES = 'kesearchExtended.freshness.types';
    public const AUTOCOMPLETE = 'kesearchExtended.autocomplete.enabled';
    public const AUTOCOMPLETE_STARTING_POINTS = 'kesearchExtended.autocomplete.startingPoints';
    public const AUTOCOMPLETE_MIN_LENGTH = 'kesearchExtended.autocomplete.minLength';
    public const AUTOCOMPLETE_MAX_SUGGESTIONS = 'kesearchExtended.autocomplete.maxSuggestions';
    public const AUTOCOMPLETE_PHRASES = 'kesearchExtended.autocomplete.phrases.enabled';
    public const AUTOCOMPLETE_PHRASES_MIN_DAYS = 'kesearchExtended.autocomplete.phrases.minDays';
    public const AUTOCOMPLETE_PHRASES_BLOCKLIST = 'kesearchExtended.autocomplete.phrases.blocklist';
    public const AUTOCOMPLETE_SEMANTIC = 'kesearchExtended.autocomplete.semantic.enabled';
    public const SPELLING = 'kesearchExtended.spelling.enabled';
    public const HYBRID = 'kesearchExtended.hybrid.enabled';
    public const HYBRID_SEMANTIC_RESULTS = 'kesearchExtended.hybrid.semanticResults';
    public const ANSWER = 'kesearchExtended.answer.enabled';
    public const ANSWER_MAX_QUESTION_LENGTH = 'kesearchExtended.answer.maxQuestionLength';
    public const ANSWER_STARTING_POINTS = 'kesearchExtended.answer.startingPoints';
    public const ANSWER_MAX_SOURCES = 'kesearchExtended.answer.maxSources';
    public const ANSWER_MAX_SOURCE_LENGTH = 'kesearchExtended.answer.maxSourceLength';
    public const ANSWER_SOURCE_TYPES = 'kesearchExtended.answer.sourceTypes';
    public const ANSWER_PROMPT = 'kesearchExtended.answer.prompt';
    public const SEARCH_API = 'kesearchExtended.searchApi.enabled';
    public const EXPORT = 'kesearchExtended.export.enabled';
    public const EXPORT_TOKEN_ENV = 'kesearchExtended.export.tokenEnv';
    public const EXPORT_STARTING_POINTS = 'kesearchExtended.export.startingPoints';
    public const ZERO_RESULTS_DISMISS_DAYS = 'kesearchExtended.zeroResults.dismissDays';
    public const MOST_SEARCHED_STARTING_POINTS = 'kesearchExtended.mostSearched.startingPoints';
    public const MOST_SEARCHED_DAYS = 'kesearchExtended.mostSearched.days';
    public const MOST_SEARCHED_CACHE_LIFETIME = 'kesearchExtended.mostSearched.cacheLifetime';
    public const RELATED_STARTING_POINTS = 'kesearchExtended.related.startingPoints';
    public const RELATED_CACHE_LIFETIME = 'kesearchExtended.related.cacheLifetime';

    public const EXPECTATIONS_STARTING_POINTS = 'kesearchExtended.expectations.startingPoints';

    public const STORAGE_PID = 'kesearchExtended.storagePid';

    private const DEFAULTS = [
        self::RANKING_FACTOR => true,
        self::SYNONYMS => true,
        self::SYNONYMS_ZERO_RESULT_PROPOSALS => false,
        self::PINNED_RESULTS => true,
        self::BOOST_KEYWORDS => false,
        self::BOOST_KEYWORDS_WEIGHT => 2.0,
        self::FRESHNESS_TYPES => [],
        self::AUTOCOMPLETE => false,
        self::AUTOCOMPLETE_STARTING_POINTS => '',
        self::AUTOCOMPLETE_MIN_LENGTH => 3,
        self::AUTOCOMPLETE_MAX_SUGGESTIONS => 8,
        self::AUTOCOMPLETE_PHRASES => false,
        self::AUTOCOMPLETE_PHRASES_MIN_DAYS => 3,
        self::AUTOCOMPLETE_PHRASES_BLOCKLIST => [],
        self::AUTOCOMPLETE_SEMANTIC => false,
        self::SPELLING => false,
        self::HYBRID => false,
        self::HYBRID_SEMANTIC_RESULTS => 20,
        self::ANSWER => false,
        self::ANSWER_MAX_QUESTION_LENGTH => 200,
        self::ANSWER_STARTING_POINTS => '',
        self::ANSWER_MAX_SOURCES => 5,
        self::ANSWER_MAX_SOURCE_LENGTH => 2000,
        self::ANSWER_SOURCE_TYPES => 'page,content,news',
        self::ANSWER_PROMPT => 'Answer briefly, in plain text and in the language of the question.',
        self::SEARCH_API => false,
        self::EXPORT => false,
        self::EXPORT_TOKEN_ENV => '',
        self::EXPORT_STARTING_POINTS => '',
        self::ZERO_RESULTS_DISMISS_DAYS => 90,
        self::MOST_SEARCHED_STARTING_POINTS => '',
        self::MOST_SEARCHED_DAYS => 30,
        self::MOST_SEARCHED_CACHE_LIFETIME => 86400,
        self::RELATED_STARTING_POINTS => '',
        self::RELATED_CACHE_LIFETIME => 86400,
        self::EXPECTATIONS_STARTING_POINTS => '',
        self::STORAGE_PID => 0,
    ];

    public function isRankingFactorEnabled(): bool
    {
        return (bool)$this->get(self::RANKING_FACTOR);
    }

    public function isSynonymsEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::SYNONYMS, $site);
    }

    public function isZeroResultProposalsEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::SYNONYMS_ZERO_RESULT_PROPOSALS, $site);
    }

    public function isPinnedResultsEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::PINNED_RESULTS, $site);
    }

    public function isBoostKeywordsEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::BOOST_KEYWORDS, $site);
    }

    public function getBoostKeywordsWeight(): float
    {
        return (float)$this->get(self::BOOST_KEYWORDS_WEIGHT);
    }

    /**
     * @return list<string>
     */
    public function getFreshnessTypes(?Site $site = null): array
    {
        return $this->getList(self::FRESHNESS_TYPES, $site);
    }

    public function isAutocompleteEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::AUTOCOMPLETE, $site);
    }

    /**
     * @return list<int>
     */
    public function getAutocompleteStartingPoints(?Site $site = null): array
    {
        return $this->getPageIds(self::AUTOCOMPLETE_STARTING_POINTS, $site);
    }

    public function getAutocompleteMinLength(?Site $site = null): int
    {
        return (int)$this->get(self::AUTOCOMPLETE_MIN_LENGTH, $site);
    }

    public function getAutocompleteMaxSuggestions(?Site $site = null): int
    {
        return (int)$this->get(self::AUTOCOMPLETE_MAX_SUGGESTIONS, $site);
    }

    public function isAutocompletePhrasesEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::AUTOCOMPLETE_PHRASES, $site);
    }

    public function getAutocompletePhrasesMinDays(?Site $site = null): int
    {
        return (int)$this->get(self::AUTOCOMPLETE_PHRASES_MIN_DAYS, $site);
    }

    /**
     * @return list<string>
     */
    public function getAutocompletePhrasesBlocklist(?Site $site = null): array
    {
        return $this->getList(self::AUTOCOMPLETE_PHRASES_BLOCKLIST, $site);
    }

    public function isAutocompleteSemanticEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::AUTOCOMPLETE_SEMANTIC, $site);
    }

    public function isSpellingEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::SPELLING, $site);
    }

    public function isHybridEnabled(): bool
    {
        return (bool)$this->get(self::HYBRID);
    }

    public function isAnswerEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::ANSWER, $site);
    }

    public function getAnswerMaxQuestionLength(?Site $site = null): int
    {
        return (int)$this->get(self::ANSWER_MAX_QUESTION_LENGTH, $site);
    }

    /**
     * @return list<int>
     */
    public function getAnswerStartingPoints(?Site $site = null): array
    {
        return $this->getPageIds(self::ANSWER_STARTING_POINTS, $site);
    }

    public function getAnswerMaxSources(?Site $site = null): int
    {
        return max(1, (int)$this->get(self::ANSWER_MAX_SOURCES, $site));
    }

    public function getAnswerMaxSourceLength(?Site $site = null): int
    {
        return max(1, (int)$this->get(self::ANSWER_MAX_SOURCE_LENGTH, $site));
    }

    /**
     * @return list<string>
     */
    public function getAnswerSourceTypes(?Site $site = null): array
    {
        return GeneralUtility::trimExplode(',', (string)$this->get(self::ANSWER_SOURCE_TYPES, $site), true);
    }

    public function getAnswerPrompt(?Site $site = null): string
    {
        return trim((string)$this->get(self::ANSWER_PROMPT, $site));
    }

    public function isSearchApiEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::SEARCH_API, $site);
    }

    public function isExportEnabled(?Site $site = null): bool
    {
        return (bool)$this->get(self::EXPORT, $site);
    }

    public function getExportTokenEnv(?Site $site = null): string
    {
        return trim((string)$this->get(self::EXPORT_TOKEN_ENV, $site));
    }

    /**
     * @return list<int>
     */
    public function getExportStartingPoints(?Site $site = null): array
    {
        return $this->getPageIds(self::EXPORT_STARTING_POINTS, $site);
    }

    public function getZeroResultsDismissDays(?Site $site = null): int
    {
        return max(0, (int)$this->get(self::ZERO_RESULTS_DISMISS_DAYS, $site));
    }

    /**
     * @return list<int>
     */
    public function getMostSearchedStartingPoints(?Site $site = null): array
    {
        return $this->getPageIds(self::MOST_SEARCHED_STARTING_POINTS, $site);
    }

    public function getMostSearchedDays(?Site $site = null): int
    {
        return max(1, (int)$this->get(self::MOST_SEARCHED_DAYS, $site));
    }

    public function getMostSearchedCacheLifetime(?Site $site = null): int
    {
        return max(60, (int)$this->get(self::MOST_SEARCHED_CACHE_LIFETIME, $site));
    }

    /**
     * @return list<int>
     */
    public function getRelatedStartingPoints(?Site $site = null): array
    {
        return $this->getPageIds(self::RELATED_STARTING_POINTS, $site);
    }

    public function getRelatedCacheLifetime(?Site $site = null): int
    {
        return max(60, (int)$this->get(self::RELATED_CACHE_LIFETIME, $site));
    }

    /**
     * @return list<int>
     */
    public function getExpectationsStartingPoints(?Site $site = null): array
    {
        return $this->getPageIds(self::EXPECTATIONS_STARTING_POINTS, $site);
    }

    /**
     * The folder with the index of the site and its records managed by files.
     */
    public function getStoragePid(?Site $site = null): int
    {
        return (int)$this->get(self::STORAGE_PID, $site);
    }

    public function getHybridSemanticResults(): int
    {
        return max(1, (int)$this->get(self::HYBRID_SEMANTIC_RESULTS));
    }

    /**
     * @param key-of<self::DEFAULTS> $key
     * @return list<int>
     */
    private function getPageIds(string $key, ?Site $site): array
    {
        $pageIds = GeneralUtility::intExplode(',', (string)$this->get($key, $site), true);

        return array_values(array_filter($pageIds, static fn (int $pageId): bool => $pageId > 0));
    }

    /**
     * @param key-of<self::DEFAULTS> $key
     * @return list<string>
     */
    private function getList(string $key, ?Site $site): array
    {
        $entries = (array)$this->get($key, $site);

        return array_values(array_filter(array_map(static fn (mixed $entry): string => trim((string)$entry), $entries), static fn (string $entry): bool => $entry !== ''));
    }

    /**
     * @param key-of<self::DEFAULTS> $key
     */
    private function get(string $key, ?Site $site = null): mixed
    {
        return ($site ?? $this->getCurrentSite())?->getSettings()->get($key) ?? self::DEFAULTS[$key];
    }

    private function getCurrentSite(): ?Site
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;

        return $site instanceof Site ? $site : null;
    }
}
