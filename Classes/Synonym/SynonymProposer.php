<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymPrompt;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggesterInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggestionFailedException;
use Xima\XimaTypo3KesearchExtended\Autocomplete\SearchPhraseFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;

/**
 * Proposes synonym groups for the phrases the autocomplete could suggest and,
 * if the site wants it, for phrases without results. The groups are created
 * hidden, so the search uses none before an editor does.
 *
 * @internal
 */
final readonly class SynonymProposer
{
    private const MAX_PHRASE_LENGTH = 100;

    public function __construct(
        private SearchPhraseFinder $searchPhraseFinder,
        private ZeroResultPhraseFinder $zeroResultPhraseFinder,
        private SynonymSuggesterInterface $synonymSuggester,
        private SynonymRepository $synonymRepository,
        private AskedPhraseRepository $askedPhraseRepository,
        private SiteStartingPoints $siteStartingPoints,
        private FeatureSettings $featureSettings,
    ) {
    }

    /**
     * @return list<int>
     */
    public function findStartingPoints(Site $site): array
    {
        return $this->siteStartingPoints->inside($site, $this->featureSettings->getAutocompleteStartingPoints($site));
    }

    /**
     * Needs an authenticated backend user: AiM enforces its budgets per user.
     */
    public function propose(Site $site, SiteLanguage $language, ProposalRun $run): void
    {
        $startingPoints = $this->findStartingPoints($site);
        if ($startingPoints === [] || $run->isComplete()) {
            return;
        }

        $languageId = $language->getLanguageId();
        $known = [];
        foreach ([
            ...$this->synonymRepository->findAllTerms($startingPoints, $languageId),
            ...$this->askedPhraseRepository->findByPagesAndLanguage($startingPoints, $languageId),
        ] as $term) {
            $known[$this->normalize($term)] = true;
        }

        $blocklist = $this->featureSettings->getAutocompletePhrasesBlocklist($site);
        foreach ($this->findPhrases($site, $startingPoints, $languageId, $blocklist) as ['phrase' => $searchPhrase, 'pid' => $pageId, 'withoutResults' => $withoutResults]) {
            $phrase = SynonymPrompt::cleanTerm($searchPhrase);
            // Cleaning can join words to a blocked entry.
            if ($phrase === '' || mb_strlen($phrase) > self::MAX_PHRASE_LENGTH || isset($known[$this->normalize($phrase)])
                || $this->searchPhraseFinder->isBlocked($phrase, $blocklist)) {
                continue;
            }
            if ($withoutResults && $this->zeroResultPhraseFinder->isMisspelled($phrase, $startingPoints, $languageId)) {
                continue;
            }
            // The operators can keep the group from applying to such a search.
            if ($this->zeroResultPhraseFinder->wasSearchedWithOperators($searchPhrase, $site, $startingPoints, $languageId)) {
                continue;
            }
            $known[$this->normalize($phrase)] = true;
            $run->requests++;

            try {
                $suggestion = $this->synonymSuggester->suggest($phrase, $language->getLocale()->getLanguageCode());
                if ($suggestion->synonyms !== [] && (!$withoutResults || $this->hasFindableSynonym($suggestion->synonyms, $site, $startingPoints, $languageId))) {
                    $proposal = new SynonymProposal($pageId, $languageId, $phrase, $suggestion->synonyms, $suggestion->model, $withoutResults);
                    if (!$run->dryRun && !$this->createHiddenGroup($proposal)) {
                        $run->failed(sprintf('TYPO3 refused to create a synonym group on page %d, see the system log.', $pageId));
                        if ($run->isComplete()) {
                            return;
                        }
                        continue;
                    }
                    $run->proposals[] = $proposal;
                    foreach ($suggestion->synonyms as $synonym) {
                        $known[$this->normalize($synonym)] = true;
                    }
                }
                if (!$run->dryRun) {
                    $this->askedPhraseRepository->add($startingPoints, $languageId, $phrase);
                }
                $run->succeeded();
            } catch (SynonymSuggestionFailedException $exception) {
                $run->failed($exception->getMessage());
            }

            if ($run->isComplete()) {
                return;
            }
        }
    }

    /**
     * @param list<int> $startingPoints
     * @param list<string> $blocklist
     * @return iterable<array{phrase: string, pid: int, withoutResults: bool}>
     */
    private function findPhrases(Site $site, array $startingPoints, int $languageId, array $blocklist): iterable
    {
        $minDays = $this->featureSettings->getAutocompletePhrasesMinDays($site);
        foreach ($this->searchPhraseFinder->findAll($startingPoints, $languageId, $minDays, $blocklist) as $phrase) {
            yield [...$phrase, 'withoutResults' => false];
        }
        if (!$this->featureSettings->isZeroResultProposalsEnabled($site)) {
            return;
        }
        foreach ($this->zeroResultPhraseFinder->find($site, $startingPoints, $languageId) as $phrase) {
            yield [...$phrase, 'withoutResults' => true];
        }
    }

    /**
     * @param non-empty-list<string> $synonyms
     * @param list<int> $startingPoints
     */
    private function hasFindableSynonym(array $synonyms, Site $site, array $startingPoints, int $languageId): bool
    {
        foreach ($synonyms as $synonym) {
            if ($this->searchPhraseFinder->hasPublicResultForSynonym($synonym, $site, $startingPoints, $languageId)) {
                return true;
            }
        }

        return false;
    }

    private function createHiddenGroup(SynonymProposal $proposal): bool
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            SynonymRepository::TABLE => [
                StringUtility::getUniqueId('NEW') => [
                    'pid' => $proposal->pageId,
                    'sys_language_uid' => $proposal->languageId,
                    'terms' => implode("\n", [$proposal->phrase, ...$proposal->synonyms]),
                    'mode' => SynonymGroup::MODE_EQUIVALENT,
                    'hidden' => 1,
                    'source_phrase' => $proposal->phrase,
                    'ai_model' => $proposal->model,
                    'without_results' => (int)$proposal->withoutResults,
                ],
            ],
        ], []);
        $dataHandler->process_datamap();

        return $dataHandler->errorLog === [];
    }

    private function normalize(string $term): string
    {
        return mb_strtolower(SynonymPrompt::cleanTerm($term));
    }
}
