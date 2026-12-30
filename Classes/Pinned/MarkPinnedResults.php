<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use Tpwd\KeSearch\Plugins\PluginBase;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Marks pinned results in the result list. The label is part of the title, so
 * the templates of ke_search and of projects show it without a change.
 *
 * @internal
 */
final readonly class MarkPinnedResults
{
    private const LABEL = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_pinned.xlf:recommended';

    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
    ) {
    }

    /**
     * @param array<string, mixed> $tempMarkerArray
     * @param array<string, mixed> $row
     */
    public function additionalResultMarker(array &$tempMarkerArray, array $row, PluginBase $plugin): void
    {
        $tempMarkerArray['pinned'] = (int)($row[PinnedResultsQuery::COLUMN] ?? 0) > 0;
        $language = $plugin->getRequest()?->getAttribute('language');
        if (!$tempMarkerArray['pinned'] || !$language instanceof SiteLanguage) {
            return;
        }
        $label = $this->languageServiceFactory->createFromSiteLanguage($language)->sL(self::LABEL);
        $tempMarkerArray['title'] .= ' <span class="tx-ximatypo3kesearchextended-pinned">' . htmlspecialchars($label) . '</span>';
    }
}
