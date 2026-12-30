<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\SearchWord;

use Tpwd\KeSearch\Domain\Search\SearchContextInterface;
use Tpwd\KeSearch\Lib\Searchphrase;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResults;
use Xima\XimaTypo3KesearchExtended\Synonym\ExpandedSearchWords;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymExpander;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * Registered for the search word hooks of both the plugins and SearchService.
 *
 * Only the phrases of the query change: "sword" and "swords" keep the input of
 * the visitor, because the search statistics are built from them. The one
 * exception is a search for short words only, see below.
 *
 * @internal
 */
final readonly class SearchWordHook
{
    public function __construct(
        private FeatureSettings $featureSettings,
        private SynonymRepository $synonymRepository,
        private Context $context,
        private PinnedResults $pinnedResults,
    ) {
    }

    /**
     * @param array<string, mixed> $searchWordInformation
     */
    public function modifySearchWords(array &$searchWordInformation, SearchContextInterface $searchContext): void
    {
        $typedSearchWord = $searchContext->getPiVars()['sword'] ?? '';
        if (!is_string($typedSearchWord) || trim($typedSearchWord) === '') {
            return;
        }
        $searchphrase = GeneralUtility::makeInstance(Searchphrase::class);
        $searchphrase->initialize($searchContext);
        $typedSearchWord = $searchphrase->checkAgainstDefaultValue(trim($typedSearchWord));
        // Same pages and language as the WHERE of ke_search
        $pageIds = $searchContext->pi_getPidList($searchContext->getStartingPoints());
        $languageId = (int)$this->context->getPropertyFromAspect('language', 'id', 0);

        $site = $searchContext->getRequest()?->getAttribute('site');
        if ($this->featureSettings->isSynonymsEnabled($site instanceof Site ? $site : null)) {
            $this->addSynonyms($searchWordInformation, $typedSearchWord, $searchphrase, $pageIds, $languageId);
        }
        if (($searchWordInformation['wordsAgainst'] ?? '') === '') {
            $this->keepShortPinnedPhrase($searchWordInformation, $typedSearchWord, $searchContext, $languageId);
        }
    }

    /**
     * @param array<string, mixed> $searchWordInformation
     */
    private function addSynonyms(array &$searchWordInformation, string $typedSearchWord, Searchphrase $searchphrase, string $pageIds, int $languageId): void
    {
        $groups = $this->synonymRepository->findByPagesAndLanguage($pageIds, $languageId);
        if ($groups === []) {
            return;
        }

        $expandedSearchWords = (new SynonymExpander($groups))->expand($typedSearchWord, $searchphrase);
        if (!$expandedSearchWords instanceof ExpandedSearchWords) {
            return;
        }

        $searchWordInformation['wordsAgainst'] = $expandedSearchWords->wordsAgainst;
        $searchWordInformation['scoreAgainst'] = $expandedSearchWords->scoreAgainst;
        // ke_search removes words below the minimum length and neither scores nor runs a search without a
        // search word. If only an abbreviation was typed, the statistics then get it as typed.
        if (($searchWordInformation['sword'] ?? '') === '' && $expandedSearchWords->wordsAgainst !== '') {
            $searchWordInformation['sword'] = implode(' ', $expandedSearchWords->typedWords);
            $searchWordInformation['swords'] = $expandedSearchWords->typedWords;
        }
    }

    /**
     * Without search words ke_search lists every record. If something is pinned
     * for the short words it removed, the search shows only that.
     *
     * @param array<string, mixed> $searchWordInformation
     */
    private function keepShortPinnedPhrase(array &$searchWordInformation, string $typedSearchWord, SearchContextInterface $searchContext, int $languageId): void
    {
        if ($this->pinnedResults->findForSearch($typedSearchWord, $searchContext, $languageId) === []) {
            return;
        }
        $phrase = trim((string)preg_replace('/["\s]+/u', ' ', $typedSearchWord));
        $searchWordInformation['wordsAgainst'] = '"' . $phrase . '"';
        $searchWordInformation['scoreAgainst'] = $phrase;
        $searchWordInformation['sword'] = $phrase;
        $searchWordInformation['swords'] = explode(' ', $phrase);
        $searchContext->setHasTooShortWords(false);
        $this->pinnedResults->makeExclusive($searchContext);
    }
}
