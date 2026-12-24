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
     * @return array<string, float> score by title, in result order
     */
    private function searchScores(string $searchWord): array
    {
        $scores = [];
        foreach ($this->get(SearchService::class)->search($this->searchRequest($searchWord))->getResults() as $row) {
            $scores[(string)$row['title']] = (float)($row['score'] ?? 0);
        }

        return $scores;
    }

    /**
     * @return array<string, int>
     */
    private function tagCounts(string $searchWord): array
    {
        $searchService = $this->get(SearchService::class);
        [$context, $db] = $this->callPrivate($searchService, 'buildContextAndDb', $this->searchRequest($searchWord));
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

    private function searchRequest(string $searchWord): SearchRequest
    {
        return SearchRequest::fromArray([
            'searchWord' => $searchWord,
            'startingPoints' => '20',
            'conf' => [
                'resultsPerPage' => 10,
                'filters' => '',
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
