<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Query;

use Tpwd\KeSearch\Domain\Search\SearchExecutionContext;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Lib\Db;
use Tpwd\KeSearch\Service\SearchService;
use Xima\XimaTypo3KesearchExtended\Query\SearchQueryHook;
use Xima\XimaTypo3KesearchExtended\SearchWord\SearchWordHook;

/**
 * Runs searches through the public API of ke_search, with and without the
 * query hook of this extension, so tests compare results instead of SQL.
 */
trait SearchIndexTrait
{
    /**
     * @param array<int, string|array<string, string>> $filter selected option tag or date range by filter uid
     * @return array<string, float> score by title, in result order
     */
    private function searchScores(string $searchWord, array $filter = []): array
    {
        return array_map(
            static fn (array $row): float => (float)($row['score'] ?? 0),
            $this->searchResults($searchWord, $filter)
        );
    }

    /**
     * @param array<int, string|array<string, string>> $filter
     * @return array<string, array<string, mixed>> index rows by title, in result order
     */
    private function searchResults(string $searchWord, array $filter = []): array
    {
        $rows = [];
        foreach ($this->get(SearchService::class)->search($this->searchRequest($searchWord, $filter))->getResults() as $row) {
            $rows[(string)$row['title']] = $row;
        }

        return $rows;
    }

    /**
     * @param array<int, string|array<string, string>> $filter
     * @return array<string, int>
     */
    private function tagCounts(string $searchWord, array $filter = [], string $startingPoints = '20'): array
    {
        $searchService = $this->get(SearchService::class);
        [$context, $db] = $this->callPrivate($searchService, 'buildContextAndDb', $this->searchRequest($searchWord, $filter, $startingPoints));
        self::assertInstanceOf(SearchExecutionContext::class, $context);
        self::assertInstanceOf(Db::class, $db);
        $this->callPrivate($searchService, 'buildSearchPhrase', $context);

        $tagCounts = $db->getTagsFromSearchResult();
        ksort($tagCounts);

        return $tagCounts;
    }

    /**
     * @template T
     * @param callable(): T $search
     * @return T
     */
    private function withoutExtension(callable $search): mixed
    {
        $hooks = &$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search'];
        $registeredHooks = $hooks;
        $hooks['getQueryParts'] = array_values(array_diff($hooks['getQueryParts'], [SearchQueryHook::class]));
        $hooks['modifySearchWordsInSearchExecutionContext'] = array_values(array_diff($hooks['modifySearchWordsInSearchExecutionContext'], [SearchWordHook::class]));

        try {
            return $search();
        } finally {
            $hooks = $registeredHooks;
        }
    }

    private function registerHookBeforeExtension(string $hookClassName): void
    {
        array_unshift($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['getQueryParts'], $hookClassName);
    }

    /**
     * @param array<int, string|array<string, string>> $filter
     */
    private function searchRequest(string $searchWord, array $filter = [], string $startingPoints = '20'): SearchRequest
    {
        return SearchRequest::fromArray([
            'searchWord' => $searchWord,
            'startingPoints' => $startingPoints,
            'filter' => $filter,
            'conf' => [
                'resultsPerPage' => 10,
                'filters' => implode(',', array_keys($filter)),
                'hiddenfilters' => '',
                'sortByAdmin' => 'score desc',
                'sortWithoutSearchword' => 'sortdate desc',
            ],
        ]);
    }

    private function callPrivate(object $object, string $method, mixed ...$arguments): mixed
    {
        return (new \ReflectionMethod($object, $method))->invoke($object, ...$arguments);
    }
}
