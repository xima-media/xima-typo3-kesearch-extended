<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use Tpwd\KeSearch\Plugins\PluginBase;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\HttpUtility;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

/**
 * Adds a link with the corrected search phrase to the text ke_search shows when
 * a search finds nothing, looked up in the starting points of the plugin.
 *
 * @internal
 */
final readonly class SpellingSuggestionHook
{
    private const LABEL = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_spelling.xlf:didYouMean';

    public function __construct(
        private FeatureSettings $featureSettings,
        private SpellingCorrector $spellingCorrector,
        private LanguageServiceFactory $languageServiceFactory,
    ) {
    }

    public function noResultsHandler(string &$noResultsText, PluginBase $plugin): void
    {
        $request = $plugin->getRequest();
        $site = $request?->getAttribute('site');
        $language = $request?->getAttribute('language');
        $routing = $request?->getAttribute('routing');
        if (!$site instanceof Site || !$language instanceof SiteLanguage || !$routing instanceof PageArguments || !$this->featureSettings->isSpellingEnabled($site)) {
            return;
        }

        $pageIds = GeneralUtility::intExplode(',', $plugin->pi_getPidList($plugin->getStartingPoints()), true);
        $correctedPhrase = $this->spellingCorrector->correct($plugin->getSword(), $pageIds, $language->getLanguageId());
        if ($correctedPhrase === null) {
            return;
        }

        $url = $plugin->getContentObjectRenderer()->typoLink_URL([
            'parameter' => $routing->getPageId(),
            'additionalParams' => HttpUtility::buildQueryString([$plugin->prefixId => ['sword' => $correctedPhrase]], '&'),
        ]);
        $link = '<a href="' . htmlspecialchars($url) . '">' . htmlspecialchars($correctedPhrase) . '</a>';
        $label = htmlspecialchars($this->languageServiceFactory->createFromSiteLanguage($language)->sL(self::LABEL));

        $noResultsText .= '<p class="tx-ximatypo3kesearchextended-spelling">' . sprintf($label, $link) . '</p>';
    }
}
