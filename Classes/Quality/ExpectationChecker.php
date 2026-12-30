<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Quality;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\GroupResolver;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorRequestLimiter;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedRecordType;
use Xima\XimaTypo3KesearchExtended\Pinned\RecordIndexRows;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;

/**
 * Runs the search of a visitor for every expectation. The search of ke_search
 * only writes statistics in its plugins, so nothing is counted here.
 *
 * @internal
 */
final readonly class ExpectationChecker
{
    private const ALL_LANGUAGES = -1;

    private const RESULTS_PER_SEARCH = 500;

    /** Pseudo groups of TYPO3: everyone, and visitors without a login */
    private const ANONYMOUS_GROUPS = [0, -1];

    /** Pseudo groups of TYPO3: everyone, and visitors with any login */
    private const LOGIN_GROUPS = [0, -2];

    public function __construct(
        private ExpectationRepository $expectationRepository,
        private ExpectationSites $expectationSites,
        private ManagedRecordRepository $recordRepository,
        private FeatureSettings $featureSettings,
        private SiteStartingPoints $siteStartingPoints,
        private RecordIndexRows $recordIndexRows,
        private IndexSearch $indexSearch,
        private GroupResolver $groupResolver,
        private SiteTypoScript $siteTypoScript,
        private Context $context,
    ) {
    }

    /**
     * @param string $siteIdentifier only the expectations of this site, all if empty
     * @return list<ExpectationResult>
     */
    public function check(string $siteIdentifier = ''): array
    {
        $results = [];
        $expectations = $this->expectationRepository->findAll();
        $sites = $this->expectationSites->findSites($expectations);
        foreach ($expectations as $expectation) {
            $site = $sites[$expectation->uid] ?? null;
            if ($siteIdentifier !== '' && $siteIdentifier !== $site?->getIdentifier()) {
                continue;
            }
            if ($site instanceof Site) {
                array_push($results, ...$this->checkInSite($expectation, $site));
            } else {
                $results[] = new ExpectationResult($expectation, '', error: 'Page ' . $expectation->pageId . ', which stores the expectation, belongs to no site.');
            }
        }

        return $results;
    }

    /**
     * @return list<ExpectationResult> one per language
     */
    private function checkInSite(Expectation $expectation, Site $site): array
    {
        $fail = static fn (string $error): array => [new ExpectationResult($expectation, $site->getIdentifier(), error: $error)];

        if (!$this->hasResult($expectation)) {
            return $fail('The result ' . $expectation->record . ' does not exist.');
        }

        $configuredStartingPoints = $this->featureSettings->getExpectationsStartingPoints($site);
        $startingPoints = $configuredStartingPoints === []
            ? [$expectation->pageId]
            : $this->siteStartingPoints->inside($site, $configuredStartingPoints);
        if ($startingPoints === []) {
            return $fail('No page of the setting ' . FeatureSettings::EXPECTATIONS_STARTING_POINTS . ' is inside the site.');
        }

        $userGroups = $this->resolveUserGroups($expectation->userGroups);
        $missingGroups = array_diff($expectation->userGroups, $userGroups);
        if ($missingGroups !== []) {
            return $fail('The user groups ' . implode(', ', $missingGroups) . ' do not exist or are disabled.');
        }

        if ($expectation->languageId === self::ALL_LANGUAGES) {
            $languages = $site->getLanguages();
        } else {
            $languages = array_filter($site->getAllLanguages(), static fn (SiteLanguage $language): bool => $language->getLanguageId() === $expectation->languageId);
        }
        if ($languages === []) {
            return $fail('The site has no language ' . $expectation->languageId . '.');
        }

        return array_values(array_map(
            fn (SiteLanguage $language): ExpectationResult => new ExpectationResult(
                $expectation,
                $site->getIdentifier(),
                $language->getLocale()->getName(),
                $this->runAsVisitor($language, $userGroups, fn (): ?int => $this->findPosition($expectation, $startingPoints, $this->createRequest($site, $language))),
            ),
            $languages,
        ));
    }

    /**
     * Without this check, a result that is gone would count as absent.
     */
    private function hasResult(Expectation $expectation): bool
    {
        return preg_match('/^(\w+)_(\d+)$/D', $expectation->record, $matches) === 1
            && in_array($matches[1], PinnedRecordType::availableTables(), true)
            && $this->recordRepository->findRecordsByUids($matches[1], [(int)$matches[2]]) !== [];
    }

    /**
     * @param list<int> $startingPoints
     */
    private function findPosition(Expectation $expectation, array $startingPoints, ServerRequestInterface $request): ?int
    {
        $indexUids = $this->recordIndexRows->find([$expectation->record], '1 = 1')[0] ?? [];
        if ($indexUids === []) {
            return null;
        }
        for ($page = 1;; $page++) {
            $rows = $this->indexSearch->search($expectation->phrase, $startingPoints, self::RESULTS_PER_SEARCH, $request, page: $page);
            foreach ($rows as $index => $row) {
                if (in_array((int)$row['uid'], $indexUids, true)) {
                    return ($page - 1) * self::RESULTS_PER_SEARCH + $index + 1;
                }
            }
            if (count($rows) < self::RESULTS_PER_SEARCH) {
                return null;
            }
        }
    }

    /**
     * @param list<int> $userGroups
     * @return list<int> the groups and their subgroups, as a login resolves them
     */
    private function resolveUserGroups(array $userGroups): array
    {
        if ($userGroups === []) {
            return [];
        }
        $groups = $this->groupResolver->resolveGroupsForUser(['usergroup' => implode(',', $userGroups)], 'fe_groups');

        return array_map(intval(...), array_column($groups, 'uid'));
    }

    private function createRequest(Site $site, SiteLanguage $language): ServerRequestInterface
    {
        $request = (new ServerRequest($language->getBase(), 'GET'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('site', $site)
            ->withAttribute('language', $language)
            ->withAttribute(VisitorRequestLimiter::UNCOUNTED, true);

        return $request->withAttribute('frontend.typoscript', $this->siteTypoScript->load($site, $request));
    }

    /**
     * @template T
     * @param list<int> $userGroups
     * @param callable(): T $search
     * @return T
     */
    private function runAsVisitor(SiteLanguage $language, array $userGroups, callable $search): mixed
    {
        $previousLanguage = $this->context->getAspect('language');
        $previousUser = $this->context->getAspect('frontend.user');
        $this->context->setAspect('language', LanguageAspectFactory::createFromSiteLanguage($language));
        $this->context->setAspect('frontend.user', $this->createUserAspect($userGroups));
        try {
            return $search();
        } finally {
            $this->context->setAspect('language', $previousLanguage);
            $this->context->setAspect('frontend.user', $previousUser);
        }
    }

    /**
     * TypoScript can tell visitors with a login from others, so a visitor with
     * user groups needs a user, one no condition can mean.
     *
     * @param list<int> $userGroups
     */
    private function createUserAspect(array $userGroups): UserAspect
    {
        if ($userGroups === []) {
            return new UserAspect(null, self::ANONYMOUS_GROUPS);
        }
        $user = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $user->user = [$user->userid_column => PHP_INT_MAX, $user->username_column => ''];

        return new UserAspect($user, [...self::LOGIN_GROUPS, ...$userGroups]);
    }
}
