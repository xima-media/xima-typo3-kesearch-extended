<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\SourceRecordAccess;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymPrompt;
use Xima\XimaTypo3KesearchExtended\Autocomplete\SearchPhraseFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;
use Xima\XimaTypo3KesearchExtended\Statistics\ZeroResultPhraseRepository;
use Xima\XimaTypo3KesearchExtended\Suggestion\SpellingCorrector;

/**
 * Finds the phrases without results that may be sent to an AI provider.
 *
 * No public content vouches for such a phrase, unlike for the phrases of the
 * autocomplete. It has to come from pages every visitor may open and must not
 * look like personal data.
 *
 * @internal
 */
final readonly class ZeroResultPhraseFinder
{
    private const ANONYMOUS_GROUPS = [0, -1];

    public function __construct(
        private ZeroResultPhraseRepository $zeroResultPhraseRepository,
        private SearchPhraseFinder $searchPhraseFinder,
        private SpellingCorrector $spellingCorrector,
        private SiteStartingPoints $siteStartingPoints,
        private FeatureSettings $featureSettings,
        private ConnectionPool $connectionPool,
        private LinkService $linkService,
    ) {
    }

    /**
     * @param list<int> $startingPoints
     * @return iterable<array{phrase: string, pid: int}> pid is the starting point the phrase was searched on
     */
    public function find(Site $site, array $startingPoints, int $languageId): iterable
    {
        $blocklist = $this->featureSettings->getAutocompletePhrasesBlocklist($site);
        foreach ($startingPoints as $startingPoint) {
            $phrases = $this->zeroResultPhraseRepository->find(
                $startingPoint,
                $languageId,
                $this->featureSettings->getAutocompletePhrasesMinDays($site),
                $this->featureSettings->getZeroResultsDismissDays($site),
                $this->findPublicSearchPages($site, $startingPoint, $languageId),
                maxPhrases: null,
            );
            foreach ($phrases as $phrase) {
                if (!$this->searchPhraseFinder->isBlocked($phrase->phrase, $blocklist)
                    && !PersonalDataCheck::isSuspicious($phrase->phrase)
                    && !PersonalDataCheck::isSuspicious(SynonymPrompt::cleanTerm($phrase->phrase))
                ) {
                    yield ['phrase' => $phrase->phrase, 'pid' => $startingPoint];
                }
            }
        }
    }

    /**
     * @param list<int> $startingPoints
     */
    public function isMisspelled(string $phrase, array $startingPoints, int $languageId): bool
    {
        return $this->spellingCorrector->correct($phrase, $startingPoints, $languageId) !== null;
    }

    /**
     * ke_search removes operators and quotes before it stores a phrase. They
     * only show in searches that found nothing although the plain words do.
     *
     * @param list<int> $startingPoints
     */
    public function wasSearchedWithOperators(string $phrase, Site $site, array $startingPoints, int $languageId): bool
    {
        $searchedStartingPoints = $this->zeroResultPhraseRepository->findStartingPointsWithoutAnyResult($phrase, $startingPoints, $languageId);
        foreach ($searchedStartingPoints as $startingPoint) {
            if (!$this->searchPhraseFinder->hasPublicResultForPlainWords($phrase, $site, $startingPoint, $languageId)) {
                return false;
            }
        }

        return $searchedStartingPoints !== [];
    }

    /**
     * @return list<int>
     */
    private function findPublicSearchPages(Site $site, int $startingPoint, int $languageId): array
    {
        $context = new Context();
        $context->setAspect('frontend.user', new UserAspect(null, self::ANONYMOUS_GROUPS));
        $pageAccess = new SourceRecordAccess($this->connectionPool, $context, $this->linkService);

        return array_values(array_filter(
            $this->siteStartingPoints->inside($site, $this->zeroResultPhraseRepository->findSearchPages($startingPoint, $languageId)),
            static fn (int $pageId): bool => $pageAccess->isPageVisible($pageId, $languageId),
        ));
    }
}
