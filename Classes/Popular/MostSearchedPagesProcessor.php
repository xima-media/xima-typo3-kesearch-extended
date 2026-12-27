<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Popular;

use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\DataProcessorInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\SourceRecordAccess;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;

/**
 * Adds the pages of the content element "Most searched pages" as `pages`:
 * the editorial links first, then the most searched pages, up to the number
 * of the element and each page once. Only pages of the site that the visitor
 * may see in the language of the request are listed.
 *
 * The page cache gets the tags of the editorial links, their translations and
 * their parents and expires at their next scheduled visibility change; the
 * ranking does the same for its pages.
 */
final readonly class MostSearchedPagesProcessor implements DataProcessorInterface
{
    public const CONTENT_TYPE = 'ximatypo3kesearchextended_mostsearched';
    public const EDITORIAL_PAGES_FIELD = 'tx_ximatypo3kesearchextended_pages';
    public const LIMIT_FIELD = 'tx_ximatypo3kesearchextended_limit';
    private const DEFAULT_LIMIT = 5;

    public function __construct(
        private MostSearchedPages $mostSearchedPages,
        private SourceRecordAccess $sourceRecordAccess,
        private SiteStartingPoints $siteStartingPoints,
        private Context $context,
    ) {
    }

    /**
     * @param array<mixed> $contentObjectConfiguration
     * @param array<mixed> $processorConfiguration
     * @param array<mixed> $processedData
     * @return array<mixed>
     */
    public function process(ContentObjectRenderer $cObj, array $contentObjectConfiguration, array $processorConfiguration, array $processedData): array
    {
        $request = $cObj->getRequest();
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        $processedData['pages'] = [];
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return $processedData;
        }

        $languageId = $language->getLanguageId();
        $limit = max(0, (int)($cObj->data[self::LIMIT_FIELD] ?? 0));
        $limit = $limit === 0 ? self::DEFAULT_LIMIT : min($limit, MostSearchedPages::MAX_PAGES);
        $editorialPageIds = GeneralUtility::intExplode(',', (string)($cObj->data[self::EDITORIAL_PAGES_FIELD] ?? ''), true);
        $editorialPages = $this->addVisiblePages([], $editorialPageIds, $limit, $site, $languageId);
        $pages = $editorialPages;
        if (count($pages) < $limit) {
            $pages = $this->addVisiblePages($pages, $this->mostSearchedPages->find($site, $languageId, $request), $limit, $site, $languageId);
        }

        $cacheCollector = $request->getAttribute('frontend.cache.collector');
        if ($cacheCollector instanceof CacheDataCollector) {
            $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
            $cacheCollector->addCacheTags(...array_map(static fn (string $tag): CacheTag => new CacheTag($tag), $this->sourceRecordAccess->findPageCacheTags($editorialPageIds, $languageId)));
            foreach ($editorialPageIds as $pageId) {
                $nextChange = $this->sourceRecordAccess->findNextVisibilityChange($pageId, $languageId);
                if ($nextChange !== null) {
                    $cacheCollector->restrictMaximumLifetime(max(1, $nextChange - $now));
                }
            }
        }

        $processedData['pages'] = array_values($pages);

        return $processedData;
    }

    /**
     * @param array<int, array<string, mixed>> $pages by uid
     * @param list<int> $pageIds
     * @return array<int, array<string, mixed>> by uid, in the language of the request
     */
    private function addVisiblePages(array $pages, array $pageIds, int $limit, Site $site, int $languageId): array
    {
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class);
        foreach ($pageIds as $pageId) {
            if (count($pages) >= $limit) {
                break;
            }
            if ($pageId <= 0
                || isset($pages[$pageId])
                || $this->siteStartingPoints->inside($site, [$pageId]) === []
                || !$this->sourceRecordAccess->isPageVisible($pageId, $languageId)
            ) {
                continue;
            }
            $page = $pageRepository->getPage($pageId);
            if ($page !== [] && (int)$page['doktype'] < PageRepository::DOKTYPE_SPACER) {
                $pages[$pageId] = $page;
            }
        }

        return $pages;
    }
}
