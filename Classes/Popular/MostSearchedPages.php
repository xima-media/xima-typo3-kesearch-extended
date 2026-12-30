<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Popular;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\SourceRecordAccess;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;
use Xima\XimaTypo3KesearchExtended\Statistics\FrequentPhraseQuery;

/**
 * Ranks the pages of a site that successful searches lead to.
 *
 * The statistics of ke_search do not store which result a visitor opened, so a
 * phrase counts for the best page result the current visitor gets for it. Like
 * every feature built on the statistics, a phrase needs searches on several
 * days, and pages rank by the days their phrases were searched: ke_search logs
 * every result page as a search, so a single visitor could page a phrase up.
 *
 * The ranking depends on the pages the visitor may see, so it is cached per
 * site, language and frontend user groups. A page showing it is cached no
 * longer than the ranking and carries its tags, including those of pages it
 * does not list.
 *
 * @internal
 */
final readonly class MostSearchedPages
{
    public const MAX_PAGES = 20;
    private const MAX_PHRASES = 50;
    private const RESULTS_PER_PHRASE = 10;
    private const CANDIDATE_BATCHES = 10;
    private const SECONDS_PER_DAY = 86400;

    public function __construct(
        private FrequentPhraseQuery $frequentPhraseQuery,
        private IndexSearch $indexSearch,
        private SourceRecordAccess $sourceRecordAccess,
        private SiteStartingPoints $siteStartingPoints,
        private FeatureSettings $featureSettings,
        private Context $context,
        private ConnectionPool $connectionPool,
        private FrontendInterface $mostSearchedCache,
        private PinnedResultRepository $pinnedResultRepository,
    ) {
    }

    /**
     * @return list<int> uids of pages in the default language, the most searched first
     */
    public function find(Site $site, int $languageId, ServerRequestInterface $request): array
    {
        $startingPoints = $this->siteStartingPoints->inside($site, $this->featureSettings->getMostSearchedStartingPoints($site));
        if ($startingPoints === []) {
            return [];
        }

        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $days = $this->featureSettings->getMostSearchedDays($site);
        $minDays = $this->featureSettings->getAutocompletePhrasesMinDays($site);
        $identifier = $this->cacheIdentifier($site, $languageId, $startingPoints, $days, $minDays);
        $ranking = $this->mostSearchedCache->get($identifier);
        if (!is_array($ranking)) {
            [$winners, $dependencies] = $this->rank($site, $languageId, $startingPoints, $now - $days * self::SECONDS_PER_DAY, $minDays, $request);
            $lifetime = $this->lifetime($dependencies, $languageId, $this->featureSettings->getMostSearchedCacheLifetime($site), $now);
            $nextChanges = array_filter([
                $this->findNextIndexChange($startingPoints, $languageId, $now),
                $this->pinnedResultRepository->findNextChange($startingPoints, $languageId, $now),
            ], is_int(...));
            foreach ($nextChanges as $nextChange) {
                $lifetime = min($lifetime, max(1, $nextChange - $now));
            }
            $tags = [...$this->sourceRecordAccess->findPageCacheTags($dependencies, $languageId), PinnedResultRepository::TABLE];
            $ranking = ['pageIds' => array_slice($winners, 0, self::MAX_PAGES), 'tags' => $tags, 'expires' => $now + $lifetime];
            $this->mostSearchedCache->set($identifier, $ranking, $tags, $lifetime);
        }

        $cacheCollector = $request->getAttribute('frontend.cache.collector');
        if ($cacheCollector instanceof CacheDataCollector) {
            $cacheCollector->addCacheTags(...array_map(static fn (mixed $tag): CacheTag => new CacheTag((string)$tag), (array)$ranking['tags']));
            $cacheCollector->restrictMaximumLifetime(max(1, (int)$ranking['expires'] - $now));
        }

        return array_values(array_map(intval(...), (array)$ranking['pageIds']));
    }

    /**
     * @return array<string, mixed>|null the page in the language of the request, if the visitor may see it and it can be linked
     */
    public function findLinkablePage(int $pageId, int $languageId): ?array
    {
        if (!$this->sourceRecordAccess->isPageVisible($pageId, $languageId)) {
            return null;
        }
        $page = GeneralUtility::makeInstance(PageRepository::class)->getPage($pageId);

        return $page !== [] && (int)$page['doktype'] < PageRepository::DOKTYPE_SPACER ? $page : null;
    }

    /**
     * Each phrase counts for its first candidate the visitor may see. Every
     * candidate up to that one is a dependency of the ranking: if one of them
     * becomes visible or invisible, the phrase counts for another page.
     *
     * @param list<int> $startingPoints
     * @return array{list<int>, list<int>} all winners, the most searched first, and the dependencies
     */
    private function rank(Site $site, int $languageId, array $startingPoints, int $since, int $minDays, ServerRequestInterface $request): array
    {
        $weights = [];
        $dependencies = [];
        $insideSite = [];
        $visible = [];
        foreach ($this->findPhrases($startingPoints, $languageId, $since, $minDays) as $phrase) {
            [$winner, $candidateDependencies] = $this->findBestCandidate($phrase['searchphrase'], $site, $startingPoints, $languageId, $request, $insideSite, $visible);
            foreach ($candidateDependencies as $pageId) {
                $dependencies[$pageId] = $pageId;
            }
            if ($winner !== null) {
                $weights[$winner] ??= [0, 0];
                $weights[$winner][0] += $phrase['days'];
                $weights[$winner][1] += $phrase['searches'];
            }
        }
        uasort($weights, static fn (array $a, array $b): int => $b <=> $a);

        return [array_keys($weights), array_values($dependencies)];
    }

    /**
     * Only searches with results since $since count.
     *
     * @param list<int> $startingPoints
     * @return list<array{searchphrase: string, days: int, searches: int}>
     */
    private function findPhrases(array $startingPoints, int $languageId, int $since, int $minDays): array
    {
        $queryBuilder = $this->frequentPhraseQuery->create($startingPoints, $languageId, $minDays);
        $rows = $queryBuilder
            ->andWhere(
                $queryBuilder->expr()->gt(FrequentPhraseQuery::ALIAS . '.hits', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte(FrequentPhraseQuery::ALIAS . '.tstamp', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
            )
            ->addOrderBy('searches', 'DESC')
            ->addOrderBy(FrequentPhraseQuery::ALIAS . '.searchphrase')
            ->setMaxResults(self::MAX_PHRASES)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static fn (array $row): array => [
                'searchphrase' => (string)$row['searchphrase'],
                'days' => (int)$row['days'],
                'searches' => (int)$row['searches'],
            ],
            $rows,
        );
    }

    /**
     * Fetches the candidates of a phrase in batches until the first visible
     * one, so a restricted subtree that fills a batch cannot hide the eligible
     * pages behind it. Only keyword results count, so the phrases of other
     * visitors are not sent to the AI provider and use up none of the visitor
     * limits.
     *
     * @param list<int> $startingPoints
     * @param array<int, bool> $insideSite page ids already checked for membership in the site
     * @param array<int, bool> $visible page ids already checked for visibility
     * @return array{?int, list<int>} the best candidate the visitor may see, and all candidates up to it
     */
    private function findBestCandidate(string $phrase, Site $site, array $startingPoints, int $languageId, ServerRequestInterface $request, array &$insideSite, array &$visible): array
    {
        $candidates = [];
        for ($page = 1; $page <= self::CANDIDATE_BATCHES; $page++) {
            $rows = $this->indexSearch->search(
                $phrase,
                $startingPoints,
                self::RESULTS_PER_PHRASE,
                $request,
                keywordsOnly: true,
                recordTypes: ['page'],
                page: $page,
            );
            foreach ($rows as $row) {
                $pageId = (int)$row['targetpid'];
                if ($pageId <= 0) {
                    continue;
                }
                $insideSite[$pageId] ??= $this->siteStartingPoints->inside($site, [$pageId]) !== [];
                if (!$insideSite[$pageId]) {
                    continue;
                }
                $candidates[] = $pageId;
                $visible[$pageId] ??= $this->findLinkablePage($pageId, $languageId) !== null;
                if ($visible[$pageId]) {
                    return [$pageId, $candidates];
                }
            }
            if (count($rows) < self::RESULTS_PER_PHRASE) {
                break;
            }
        }

        return [null, $candidates];
    }

    /**
     * A scheduled visibility change can make a phrase count for another page.
     *
     * @param list<int> $pageIds
     */
    private function lifetime(array $pageIds, int $languageId, int $lifetime, int $now): int
    {
        foreach ($pageIds as $pageId) {
            $nextChange = $this->sourceRecordAccess->findNextVisibilityChange($pageId, $languageId);
            if ($nextChange !== null) {
                $lifetime = min($lifetime, max(1, $nextChange - $now));
            }
        }

        return $lifetime;
    }

    /**
     * @param list<int> $startingPoints
     */
    private function findNextIndexChange(array $startingPoints, int $languageId, int $now): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexSearch::TABLE);
        $queryBuilder->setRestrictions(new FrontendRestrictionContainer($this->context));
        $queryBuilder->getRestrictions()->removeByType(StartTimeRestriction::class);
        $changes = $queryBuilder
            ->selectLiteral(
                'MIN(CASE WHEN starttime > ' . $queryBuilder->createNamedParameter($now, Connection::PARAM_INT) . ' THEN starttime END) AS next_start',
                'MIN(CASE WHEN endtime > ' . $queryBuilder->createNamedParameter($now, Connection::PARAM_INT) . ' THEN endtime END) AS next_end',
            )
            ->from(IndexSearch::TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('language', $queryBuilder->createNamedParameter([-1, $languageId], Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter('page')),
            )
            ->executeQuery()
            ->fetchAssociative();
        $timestamps = array_filter($changes ?: [], is_numeric(...));

        return $timestamps === [] ? null : min(array_map(intval(...), $timestamps));
    }

    /**
     * @param list<int> $startingPoints
     */
    private function cacheIdentifier(Site $site, int $languageId, array $startingPoints, int $days, int $minDays): string
    {
        $groupIds = array_map(intval(...), (array)$this->context->getPropertyFromAspect('frontend.user', 'groupIds', [0, -1]));
        sort($groupIds);

        return sha1(serialize([
            $site->getIdentifier(),
            $languageId,
            $startingPoints,
            $days,
            $minDays,
            $this->featureSettings->isPinnedResultsEnabled($site),
            $groupIds,
            (int)$this->context->getPropertyFromAspect('workspace', 'id', 0),
            (bool)$this->context->getPropertyFromAspect('visibility', 'includeHiddenPages', false),
        ]));
    }
}
