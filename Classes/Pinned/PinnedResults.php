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
 *
 * @internal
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
     * @param string|null $condition see find()
     * @return list<int>
     */
    public function findForSearch(string $searchWord, SearchContextInterface $searchContext, int $languageId, ?string $condition = null): array
    {
        return array_map(min(...), $this->findRowsForSearch($searchWord, $searchContext, $languageId, $condition));
    }

    /**
     * @param string|null $condition see find()
     * @return list<non-empty-list<int>> all index uids of every pinned record, in the order of find()
     */
    public function findRowsForSearch(string $searchWord, SearchContextInterface $searchContext, int $languageId, ?string $condition = null): array
    {
        $site = $searchContext->getRequest()?->getAttribute('site');

        return $this->findRows(
            $searchWord,
            GeneralUtility::intExplode(',', $searchContext->pi_getPidList($searchContext->getStartingPoints()), true),
            $languageId,
            $condition,
            $site instanceof Site ? $site : null,
        );
    }

    /**
     * @param list<int> $pageIds pages that hold the index and the pinned results
     * @param string|null $condition SQL condition the index rows have to meet, by default what the visitor may find
     * @return list<int> one index uid per record in the order of the pinned results, first those pinned for the search as typed
     */
    public function find(string $searchWord, array $pageIds, int $languageId, ?string $condition = null, ?Site $site = null): array
    {
        return array_map(min(...), $this->findRows($searchWord, $pageIds, $languageId, $condition, $site));
    }

    /**
     * @param list<int> $pageIds
     * @return list<non-empty-list<int>>
     */
    private function findRows(string $searchWord, array $pageIds, int $languageId, ?string $condition, ?Site $site): array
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
