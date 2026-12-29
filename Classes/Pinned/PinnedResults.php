<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use Tpwd\KeSearch\Domain\Search\SearchContextInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Autocomplete\RecordSuggestionFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;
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
        private ConnectionPool $connectionPool,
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
        $site = $searchContext->getRequest()?->getAttribute('site');

        return $this->find(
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
     * @return list<int> index uids in the order of the pinned results, first those pinned for the search as typed
     */
    public function find(string $searchWord, array $pageIds, int $languageId, ?string $condition = null, ?Site $site = null): array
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
            : $this->findIndexRows($records, $condition ?? $this->recordSuggestionFinder->visibilityCondition($pageIds, $languageId));
    }

    /**
     * @param non-empty-list<string> $records
     * @return list<int>
     */
    private function findIndexRows(array $records, string $condition): array
    {
        $positions = [];
        foreach ($records as $position => $record) {
            if (preg_match('/^(\w+)_(\d+)$/', $record, $matches) === 1) {
                $positions[$matches[1]][(int)$matches[2]] ??= $position;
            }
        }

        $found = [];
        foreach ($positions as $table => $positionsByUid) {
            $type = PinnedRecordType::tryFrom($table);
            if ($type === null || !isset($GLOBALS['TCA'][$table])) {
                continue;
            }
            if ($type !== PinnedRecordType::Page) {
                $positionsByUid = $this->withTranslations($table, $positionsByUid);
            }
            // The condition is literal SQL of ke_search, so it is not mixed with parameters.
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexSearch::TABLE);
            $queryBuilder->getRestrictions()->removeAll();
            $uids = array_map(static fn (int $uid): string => $queryBuilder->quote((string)$uid), array_keys($positionsByUid));
            $rows = $queryBuilder
                ->select('uid')
                ->addSelectLiteral($type->uidExpression() . ' AS record_uid')
                ->from(IndexSearch::TABLE)
                ->where(
                    '(' . $condition . ')',
                    $queryBuilder->expr()->or(...array_map(
                        static fn (string $indexType): string => $queryBuilder->expr()->eq('type', $queryBuilder->quote($indexType)),
                        $type->indexTypes(),
                    )),
                    $type->uidExpression() . ' IN (' . implode(',', $uids) . ')',
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                // Several searched folders can hold an index row of the same record.
                $position = $positionsByUid[(int)$row['record_uid']];
                $found[$position] = min($found[$position] ?? PHP_INT_MAX, (int)$row['uid']);
            }
        }
        ksort($found);

        return array_values($found);
    }

    /**
     * The index row of a translated record has the uid of the translation.
     *
     * @param array<int, int> $positionsByUid
     * @return array<int, int>
     */
    private function withTranslations(string $table, array $positionsByUid): array
    {
        $parentField = (string)($GLOBALS['TCA'][$table]['ctrl']['transOrigPointerField'] ?? '');
        if ($parentField === '') {
            return $positionsByUid;
        }
        // Whether a translation is visible is up to the index.
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid')
            ->addSelect($parentField . ' AS parent_uid')
            ->from($table)
            ->where($queryBuilder->expr()->in($parentField, $queryBuilder->createNamedParameter(array_keys($positionsByUid), Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($rows as $row) {
            $positionsByUid[(int)$row['uid']] ??= $positionsByUid[(int)$row['parent_uid']];
        }

        return $positionsByUid;
    }
}
