<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Psr\Http\Message\ServerRequestInterface;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Lib\SearchHelper;
use Tpwd\KeSearch\Service\SearchService;

/**
 * Searches like the result list of ke_search, with its restrictions for user
 * groups, start and end time and language of the context, sorted by relevance
 * and without filters.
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
     * Request attribute with the only record type a search returns.
     */
    public const RECORD_TYPE = 'kesearch_extended.record_type';

    public function __construct(
        private SearchService $searchService,
    ) {
    }

    /**
     * Without a word of the minimum length ke_search searches without a search
     * word and returns every record, so nothing is searched then.
     *
     * @param list<int> $startingPoints
     * @param string|null $recordType only records of this type, like `page`
     * @return list<array<string, mixed>> index rows, the best first
     */
    public function search(
        string $phrase,
        array $startingPoints,
        int $limit,
        ServerRequestInterface $request,
        bool $keywordsOnly = false,
        ?string $recordType = null,
    ): array {
        if ($startingPoints === [] || !$this->hasSearchWord($phrase)) {
            return [];
        }
        if ($keywordsOnly) {
            $request = $request->withAttribute(self::KEYWORDS_ONLY, true);
        }
        if ($recordType !== null) {
            $request = $request->withAttribute(self::RECORD_TYPE, $recordType);
        }

        return GlobalRequest::run($request, fn (): array => array_values($this->searchService->search(new SearchRequest(
            searchWord: $phrase,
            startingPoints: implode(',', $startingPoints),
            limit: $limit,
            conf: [
                'resultsPerPage' => $limit,
                'filters' => '',
                'hiddenfilters' => '',
                'sortByAdmin' => 'score desc',
                'sortWithoutSearchword' => 'sortdate desc',
            ],
            request: $request,
        ))->getResults()));
    }

    private function hasSearchWord(string $phrase): bool
    {
        $minimumLength = (int)SearchHelper::getExtConf()['searchWordLength'];
        foreach (preg_split('/\s+/u', $phrase) ?: [] as $word) {
            if (mb_strlen(trim($word, '+-~<>*|"')) >= $minimumLength) {
                return true;
            }
        }

        return false;
    }
}
