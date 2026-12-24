<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\SearchWord;

use Tpwd\KeSearch\Domain\Search\SearchContextInterface;
use Tpwd\KeSearch\Lib\Searchphrase;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Synonym\ExpandedSearchWords;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymExpander;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * Registered for the search word hooks of both the plugins and SearchService.
 *
 * Only the phrases of the query change: "sword" and "swords" keep the input of
 * the visitor, because the search statistics are built from them. The one
 * exception is a search for abbreviations only, see below.
 */
final readonly class SearchWordHook
{
    public function __construct(
        private FeatureSettings $featureSettings,
        private SynonymRepository $synonymRepository,
        private Context $context,
    ) {
    }

    /**
     * @param array<string, mixed> $searchWordInformation
     */
    public function modifySearchWords(array &$searchWordInformation, SearchContextInterface $searchContext): void
    {
        $typedSearchWord = $searchContext->getPiVars()['sword'] ?? '';
        if (!is_string($typedSearchWord) || trim($typedSearchWord) === '' || !$this->featureSettings->isSynonymsEnabled()) {
            return;
        }

        // Same pages and language as the WHERE of ke_search
        $groups = $this->synonymRepository->findByPagesAndLanguage(
            $searchContext->pi_getPidList($searchContext->getStartingPoints()),
            (int)$this->context->getPropertyFromAspect('language', 'id', 0)
        );
        if ($groups === []) {
            return;
        }

        $searchphrase = GeneralUtility::makeInstance(Searchphrase::class);
        $searchphrase->initialize($searchContext);
        $expandedSearchWords = (new SynonymExpander($groups))
            ->expand($searchphrase->checkAgainstDefaultValue(trim($typedSearchWord)), $searchphrase);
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
}
