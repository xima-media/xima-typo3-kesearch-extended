<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Psr\Http\Message\ServerRequestInterface;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Service\SearchService;

/**
 * Searches like the result list of ke_search, with its restrictions for user
 * groups, start and end time and language of the context, sorted by relevance
 * and without filters.
 *
 * @internal
 */
final readonly class IndexSearch
{
    public const TABLE = 'tx_kesearch_index';

    /**
     * Request attribute that keeps semantic results out of a search, so it
     * sends nothing to the AI provider.
     */
    public const KEYWORDS_ONLY = 'kesearch_extended.keywords_only';

    /**
     * Request attribute with the only record types a search returns.
     */
    public const RECORD_TYPES = 'kesearch_extended.record_types';

    /**
     * Request attribute that keeps page records out of a search that may hold
     * restricted content, see PageProtection.
     */
    public const WITHOUT_RESTRICTED_CONTENT = 'kesearch_extended.without_restricted_content';

    public const REQUIRE_SEARCH_WORD = 'kesearch_extended.require_search_word';

    public function __construct(
        private SearchService $searchService,
    ) {
    }

    /**
     * Requires effective search words after the search word hooks, so an empty
     * phrase cannot return arbitrary records while short synonyms still work.
     *
     * @param list<int> $startingPoints
     * @param list<string>|null $recordTypes only records of these types, `file` includes `file:pdf`
     * @param positive-int $page
     * @return list<array<string, mixed>> index rows, the best first
     */
    public function search(
        string $phrase,
        array $startingPoints,
        int $limit,
        ServerRequestInterface $request,
        bool $keywordsOnly = false,
        ?array $recordTypes = null,
        int $page = 1,
        bool $withoutRestrictedContent = false,
    ): array {
        if ($startingPoints === [] || $recordTypes === []) {
            return [];
        }
        $request = $request->withAttribute(self::REQUIRE_SEARCH_WORD, true);
        if ($keywordsOnly) {
            $request = $request->withAttribute(self::KEYWORDS_ONLY, true);
        }
        if ($withoutRestrictedContent) {
            $request = $request->withAttribute(self::WITHOUT_RESTRICTED_CONTENT, true);
        }
        if ($recordTypes !== null) {
            $request = $request->withAttribute(self::RECORD_TYPES, $recordTypes);
        }

        return GlobalRequest::run($request, fn (): array => array_values($this->searchService->search(new SearchRequest(
            searchWord: $phrase,
            startingPoints: implode(',', $startingPoints),
            page: $page,
            limit: $limit,
            conf: [
                'resultsPerPage' => $limit,
                'filters' => '',
                'hiddenfilters' => '',
                'sortByAdmin' => 'score desc, uid asc',
                'sortWithoutSearchword' => 'sortdate desc',
            ],
            request: $request,
        ))->getResults()));
    }
}
