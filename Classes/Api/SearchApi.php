<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Api;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tpwd\KeSearch\Domain\Search\SearchExecutionContext;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Lib\Db;
use Tpwd\KeSearch\Lib\Filters;
use Tpwd\KeSearch\Lib\SearchHelper;
use Tpwd\KeSearch\Lib\Searchphrase;
use Tpwd\KeSearch\Lib\Searchresult;
use Tpwd\KeSearch\Service\SearchService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultsQuery;
use Xima\XimaTypo3KesearchExtended\Query\ResultUrlBuilder;

/**
 * Runs the search of a ke_search plugin through SearchService and returns
 * fixed fields instead of index rows.
 *
 * SearchService returns no facets, so they count the tags of all results like
 * the facets of the plugin. Its filters, hidden and preselected filters,
 * sorting and teaser settings apply; visitors can only select options of its
 * filters.
 *
 * @phpstan-type Result array{title: string, url: ?string, type: string, teaser: string, date: ?string, pinned: bool}
 * @phpstan-type FacetOption array{tag: string, title: string, results: int, selected: bool}
 * @phpstan-type Facet array{uid: int, title: string, options: list<FacetOption>}
 * @phpstan-type Response array{searchWord: string, total: int, page: int, pages: int, results: list<Result>, facets: list<Facet>}
 *
 * @internal
 */
final readonly class SearchApi
{
    private const INDEX_TABLE = 'tx_kesearch_index';

    private const UIDS_PER_TAG_QUERY = 1000;

    public function __construct(
        private SearchService $searchService,
        private EventDispatcherInterface $eventDispatcher,
        private ConnectionPool $connectionPool,
        private ResultUrlBuilder $resultUrlBuilder,
    ) {
    }

    /**
     * @param array<mixed> $parameters sword, page and filter, the selected option tags by filter uid
     * @return Response
     */
    public function search(SearchPlugin $plugin, array $parameters, ServerRequestInterface $request): array
    {
        $configuration = $plugin->configuration;
        $configuration['preselectedFilter'] = $this->preselectedFilter((string)($configuration['preselected_filters'] ?? ''));
        $searchWord = is_string($parameters['sword'] ?? null) ? trim($parameters['sword']) : '';
        $resultsPerPage = max(1, (int)$configuration['resultsPerPage']);
        $page = $this->requestedPage($parameters['page'] ?? null, $resultsPerPage);

        $context = $this->createContext($plugin, $configuration, [
            'sword' => $searchWord,
            'page' => $page,
            'filter' => $this->requestedFilter($parameters['filter'] ?? null),
        ]);
        $filters = $context->getFilters()->getFilters();
        $selectedFilter = $this->selectedFilter($filters);
        $searchPhrase = GeneralUtility::makeInstance(Searchphrase::class);
        $searchPhrase->initialize($context);
        $phrase = $searchPhrase->buildSearchPhrase();

        $searchRequest = new SearchRequest(
            searchWord: $searchWord,
            startingPoints: $plugin->startingPoints,
            filter: $selectedFilter,
            page: $page,
            sortByField: $this->isSortedByScore($configuration, (string)$phrase['sword']) ? 'score' : null,
            sortByDir: 'desc',
            limit: (int)$configuration['resultsPerPage'],
            conf: $configuration,
            request: $request,
        );
        $isEmptySearch = $phrase['sword'] === '' && $selectedFilter === [];
        $result = $isEmptySearch && !(bool)(SearchHelper::getExtConf()['allowEmptySearch'] ?? true)
            ? null
            : $this->searchService->search($searchRequest);
        $total = $result?->getTotalCount() ?? 0;
        $shownFilters = $this->shownFilters($filters, $configuration);

        return [
            'searchWord' => (string)$phrase['sword'],
            'total' => $total,
            'page' => $page,
            'pages' => (int)ceil($total / $resultsPerPage),
            'results' => $this->results($result?->getResults() ?? [], $configuration, $phrase['swords'], $request),
            'facets' => $shownFilters === []
                ? []
                : $this->facets($shownFilters, $configuration, $this->countTags($this->withoutSorting($searchRequest), $context)),
        ];
    }

    /**
     * @param array<string, mixed> $configuration
     * @param array<string, mixed> $piVars
     */
    private function createContext(SearchPlugin $plugin, array $configuration, array $piVars): SearchExecutionContext
    {
        $context = new SearchExecutionContext();
        $context->setConf($configuration);
        $context->setExtConf(SearchHelper::getExtConf());
        $context->setExtConfPremium(SearchHelper::getExtConfPremium());
        $context->setPreselectedFilter($configuration['preselectedFilter']);
        $context->setPiVars($piVars);
        $context->setStartingPoints($plugin->startingPoints);
        $db = new Db($this->eventDispatcher);
        $db->setSearchContext($context);
        $context->setDb($db);
        $filters = GeneralUtility::makeInstance(Filters::class);
        $filters->initialize($context);
        $context->setFilters($filters);

        return $context;
    }

    /**
     * @return int the first page for anything else than a page number whose offset is an integer
     */
    private function requestedPage(mixed $page, int $resultsPerPage): int
    {
        return filter_var(is_array($page) ? null : $page, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, $resultsPerPage)]]);
    }

    /**
     * Option tags by filter uid, in the form of the checkboxes of the plugin. The
     * filters of ke_search only select options of the filters of the plugin.
     *
     * @return array<int, list<string>>
     */
    private function requestedFilter(mixed $filter): array
    {
        $requestedFilter = [];
        foreach (is_array($filter) ? $filter : [] as $filterUid => $tags) {
            $tags = array_values(array_filter(is_array($tags) ? $tags : [$tags], is_string(...)));
            if (is_int($filterUid) && $tags !== []) {
                $requestedFilter[$filterUid] = $tags;
            }
        }

        return $requestedFilter;
    }

    /**
     * @param array<int, array<string, mixed>> $filters
     * @return array<int, array<int, string>> option tags by option uid and filter uid
     */
    private function selectedFilter(array $filters): array
    {
        $selectedFilter = [];
        foreach ($filters as $filter) {
            foreach ($filter['options'] as $option) {
                if (in_array($option['uid'], $filter['selectedOptions'], true)) {
                    $selectedFilter[(int)$filter['uid']][(int)$option['uid']] = (string)$option['tag'];
                }
            }
        }

        return $selectedFilter;
    }

    /**
     * The preselected options of the plugin, by filter like ke_search finds them:
     * in every filter that contains them, whether the plugin shows it or not.
     *
     * @return array<int, array<int, string>>
     */
    private function preselectedFilter(string $optionUids): array
    {
        $optionUids = GeneralUtility::intExplode(',', $optionUids, true);
        if ($optionUids === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_kesearch_filters');
        $rows = $queryBuilder
            ->select('tx_kesearch_filters.uid AS filter_uid', 'tx_kesearch_filteroptions.uid AS option_uid', 'tx_kesearch_filteroptions.tag')
            ->from('tx_kesearch_filters')
            ->from('tx_kesearch_filteroptions')
            ->where(
                $queryBuilder->expr()->in('tx_kesearch_filteroptions.uid', $queryBuilder->createNamedParameter($optionUids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->inSet('tx_kesearch_filters.options', $queryBuilder->quoteIdentifier('tx_kesearch_filteroptions.uid'), true),
            )
            ->executeQuery()
            ->fetchAllAssociative();
        $preselectedFilter = [];
        foreach ($rows as $row) {
            $preselectedFilter[(int)$row['filter_uid']][(int)$row['option_uid']] = (string)$row['tag'];
        }

        return $preselectedFilter;
    }

    /**
     * Like the plugin, which sorts by relevance once there is a search word, if
     * visitors may sort by it.
     *
     * @param array<string, mixed> $configuration
     */
    private function isSortedByScore(array $configuration, string $searchWord): bool
    {
        return (bool)($configuration['showSortInFrontend'] ?? false)
            && GeneralUtility::inList((string)($configuration['sortByVisitor'] ?? ''), 'score')
            && $searchWord !== '';
    }

    /**
     * SearchService::searchUids() selects only the uid, so the sorting must not
     * need the score.
     */
    private function withoutSorting(SearchRequest $searchRequest): SearchRequest
    {
        return new SearchRequest(
            searchWord: $searchRequest->getSearchWord(),
            startingPoints: $searchRequest->getStartingPoints(),
            filter: $searchRequest->getFilter(),
            conf: array_merge($searchRequest->getConf(), ['showSortInFrontend' => 0, 'sortByAdmin' => '', 'sortWithoutSearchword' => '']),
            request: $searchRequest->getRequest(),
        );
    }

    /**
     * @return array<string, int> number of results by tag
     */
    private function countTags(SearchRequest $searchRequest, SearchExecutionContext $context): array
    {
        $tagChar = (string)$context->getExtConf()['prePostTagChar'];
        $counts = [];
        foreach (array_chunk($this->searchService->searchUids($searchRequest), self::UIDS_PER_TAG_QUERY) as $uids) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
            $queryBuilder->getRestrictions()->removeAll();
            $tagLists = $queryBuilder
                ->select('tags')
                ->from(self::INDEX_TABLE)
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)))
                ->executeQuery()
                ->fetchFirstColumn();
            foreach ($tagLists as $tagList) {
                foreach (explode($tagChar . ',' . $tagChar, trim((string)$tagList, $tagChar)) as $tag) {
                    if ($tag !== '') {
                        $counts[$tag] = ($counts[$tag] ?? 0) + 1;
                    }
                }
            }
        }

        return $counts;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed> $configuration
     * @param list<string> $searchWords
     * @return list<Result>
     */
    private function results(array $rows, array $configuration, array $searchWords, ServerRequestInterface $request): array
    {
        $searchResult = GeneralUtility::makeInstance(Searchresult::class);
        $searchResult->setRequest($request);
        $searchResult->setPluginConfiguration(['highlightSword' => 0] + $configuration);
        $searchResult->setSwords($searchWords);
        $results = [];
        foreach ($rows as $row) {
            $searchResult->setRow($row);
            $url = $this->resultUrlBuilder->build($row, $request);
            $date = (int)$row['sortdate'];
            $results[] = [
                'title' => trim(strip_tags((string)$row['title'])),
                'url' => $url === '' ? null : $url,
                'type' => explode(':', (string)$row['type'])[0],
                'teaser' => trim($searchResult->getTeaser()),
                'date' => $date > 0 ? date(\DateTimeInterface::ATOM, $date) : null,
                'pinned' => (int)($row[PinnedResultsQuery::COLUMN] ?? 0) > 0,
            ];
        }

        return $results;
    }

    /**
     * The filters the plugin shows, without its hidden filters.
     *
     * @param array<int, array<string, mixed>> $filters
     * @param array<string, mixed> $configuration
     * @return list<array<string, mixed>>
     */
    private function shownFilters(array $filters, array $configuration): array
    {
        $hiddenFilters = GeneralUtility::intExplode(',', (string)($configuration['hiddenfilters'] ?? ''), true);

        return array_values(array_filter($filters, static fn (array $filter): bool => !in_array((int)$filter['uid'], $hiddenFilters, true)));
    }

    /**
     * The filters with the options the plugin would offer: those with results,
     * and once an option is selected only the selected ones, unless the plugin
     * shows every option.
     *
     * @param list<array<string, mixed>> $filters
     * @param array<string, mixed> $configuration
     * @param array<string, int> $tagCounts
     * @return list<Facet>
     */
    private function facets(array $filters, array $configuration, array $tagCounts): array
    {
        $showsAllOptions = $configuration['checkFilterCondition'] === 'none';
        $facets = [];
        foreach ($filters as $filter) {
            $options = [];
            foreach ($filter['options'] as $option) {
                $results = $tagCounts[(string)$option['tag']] ?? 0;
                $isSelected = in_array($option['uid'], $filter['selectedOptions'], true);
                if ($showsAllOptions || ($results > 0 && ($filter['selectedOptions'] === [] || $isSelected))) {
                    $options[] = ['tag' => (string)$option['tag'], 'title' => (string)$option['title'], 'results' => $results, 'selected' => $isSelected];
                }
            }
            if ((bool)($filter['alphabeticalsorting'] ?? false)) {
                usort($options, static fn (array $a, array $b): int => strcmp($a['title'], $b['title']));
            }
            $facets[] = ['uid' => (int)$filter['uid'], 'title' => (string)$filter['title'], 'options' => $options];
        }

        return $facets;
    }
}
