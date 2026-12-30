<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use Tpwd\KeSearch\Domain\Search\SearchContextInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Autocomplete\RecordSuggestionFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * Finds the index rows of the records pinned for a search.
 */
final readonly class PinnedResults
{
    /** @var \WeakMap<SearchContextInterface, true> searches that show nothing but pinned results */
    private \WeakMap $exclusiveSearches;

    public function __construct(
        private FeatureSettings $featureSettings,
        private PinnedResultRepository $pinnedResultRepository,
        private SynonymRepository $synonymRepository,
        private RecordSuggestionFinder $recordSuggestionFinder,
        private RecordIndexRows $recordIndexRows,
    ) {
        $this->exclusiveSearches = new \WeakMap();
    }

    public function makeExclusive(SearchContextInterface $searchContext): void
    {
        $this->exclusiveSearches[$searchContext] = true;
    }

    public function isExclusive(SearchContextInterface $searchContext): bool
    {
        return isset($this->exclusiveSearches[$searchContext]);
    }

    /**
     * @param string|null $condition SQL condition the index rows have to meet, by default what the visitor may find
     * @return list<non-empty-list<int>> see findRows()
     */
    public function findForSearch(string $searchWord, SearchContextInterface $searchContext, int $languageId, ?string $condition = null): array
    {
        $site = $searchContext->getRequest()?->getAttribute('site');

        return $this->findRows(
            $searchWord,
            GeneralUtility::intExplode(',', $searchContext->pi_getPidList($searchContext->getStartingPoints()), true),
            $languageId,
            $site instanceof Site ? $site : null,
            $condition,
        );
    }

    /**
     * @param list<int> $pageIds pages that hold the index and the pinned results
     * @return list<int> one index uid per pinned record the visitor may find, in the order of findRows()
     */
    public function find(string $searchWord, array $pageIds, int $languageId, ?Site $site = null): array
    {
        return array_map(min(...), $this->findRows($searchWord, $pageIds, $languageId, $site));
    }

    /**
     * @param list<int> $pageIds
     * @return list<non-empty-list<int>> index uids of every pinned record, in the order of the pinned results, first those pinned for the search as typed
     */
    private function findRows(string $searchWord, array $pageIds, int $languageId, ?Site $site, ?string $condition = null): array
    {
        if (!$this->featureSettings->isPinnedResultsEnabled($site)) {
            return [];
        }
        $pinnedResults = $this->pinnedResultRepository->findByPagesAndLanguage($pageIds, $languageId);
        if ($pinnedResults === []) {
            return [];
        }

        $synonymGroups = $this->featureSettings->isSynonymsEnabled($site)
            ? $this->synonymRepository->findByPagesAndLanguage(implode(',', $pageIds), $languageId)
            : [];
        $matcher = new PhraseMatcher($searchWord, $synonymGroups);
        $records = [];
        $recordsBySynonym = [];
        foreach ($pinnedResults as $pinnedResult) {
            if ($matcher->isOneOf($pinnedResult->phrases)) {
                array_push($records, ...$pinnedResult->records);
            } elseif ($matcher->isSynonymOfOneOf($pinnedResult->phrases)) {
                array_push($recordsBySynonym, ...$pinnedResult->records);
            }
        }
        $records = [...$records, ...$recordsBySynonym];

        return $records === []
            ? []
            : array_values($this->recordIndexRows->find($records, $condition ?? $this->recordSuggestionFinder->visibilityCondition($pageIds, $languageId)));
    }
}
