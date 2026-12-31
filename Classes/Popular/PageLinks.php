<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Popular;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\SourceRecordAccess;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;

/**
 * The links of the content elements that list pages: the editorial links
 * first, then the pages found automatically, up to the number of the element
 * and each page once. Only pages of the site that the visitor may see in the
 * language of the request are listed.
 *
 * The page cache gets the tags of every page checked for the list, also of
 * those left out, with their translations and parents, and expires at their
 * next scheduled visibility change.
 *
 * @internal
 */
final readonly class PageLinks
{
    public const EDITORIAL_PAGES_FIELD = 'tx_ximatypo3kesearchextended_pages';
    public const LIMIT_FIELD = 'tx_ximatypo3kesearchextended_limit';
    public const MAX_PAGES = 20;
    private const DEFAULT_LIMIT = 5;

    public function __construct(
        private SourceRecordAccess $sourceRecordAccess,
        private SiteStartingPoints $siteStartingPoints,
        private Context $context,
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param \Closure(Site, int, ServerRequestInterface): list<int> $findPageIds called with the language id if the editorial links leave places free
     * @return list<array<string, mixed>> page records in the language of the request
     */
    public function build(ContentObjectRenderer $cObj, \Closure $findPageIds): array
    {
        $request = $cObj->getRequest();
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return [];
        }

        $languageId = $language->getLanguageId();
        $limit = max(0, (int)($cObj->data[self::LIMIT_FIELD] ?? 0));
        $limit = $limit === 0 ? self::DEFAULT_LIMIT : min($limit, self::MAX_PAGES);
        $editorialPageIds = GeneralUtility::intExplode(',', (string)($cObj->data[self::EDITORIAL_PAGES_FIELD] ?? ''), true);
        $pages = $this->addVisiblePages([], $editorialPageIds, $limit, $site, $languageId, $request);
        if (count($pages) < $limit) {
            $pages = $this->addVisiblePages($pages, $findPageIds($site, $languageId, $request), $limit, $site, $languageId, $request);
        }

        return array_values($pages);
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
     * The next start or end of a page row in the index, which can change the
     * pages found automatically.
     *
     * @param list<int> $startingPoints
     */
    public function findNextIndexChange(array $startingPoints, int $languageId, int $now): ?int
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
     * @param array<int, array<string, mixed>> $pages by uid
     * @param list<int> $pageIds
     * @return array<int, array<string, mixed>> by uid, in the language of the request
     */
    private function addVisiblePages(array $pages, array $pageIds, int $limit, Site $site, int $languageId, ServerRequestInterface $request): array
    {
        $checkedPageIds = [];
        foreach ($pageIds as $pageId) {
            if (count($pages) >= $limit) {
                break;
            }
            if ($pageId <= 0 || isset($pages[$pageId])) {
                continue;
            }
            $checkedPageIds[] = $pageId;
            if ($this->siteStartingPoints->inside($site, [$pageId]) === []) {
                continue;
            }
            $page = $this->findLinkablePage($pageId, $languageId);
            if ($page !== null) {
                $pages[$pageId] = $page;
            }
        }
        $this->followChanges($checkedPageIds, $languageId, $request);

        return $pages;
    }

    /**
     * @param list<int> $pageIds
     */
    private function followChanges(array $pageIds, int $languageId, ServerRequestInterface $request): void
    {
        $cacheCollector = $request->getAttribute('frontend.cache.collector');
        if (!$cacheCollector instanceof CacheDataCollector) {
            return;
        }

        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $cacheCollector->addCacheTags(...array_map(static fn (string $tag): CacheTag => new CacheTag($tag), $this->sourceRecordAccess->findPageCacheTags($pageIds, $languageId)));
        foreach ($pageIds as $pageId) {
            $nextChange = $this->sourceRecordAccess->findNextVisibilityChange($pageId, $languageId);
            if ($nextChange !== null) {
                $cacheCollector->restrictMaximumLifetime(max(1, $nextChange - $now));
            }
        }
    }
}
