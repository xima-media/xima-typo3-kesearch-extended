<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ZeroResults;

use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Statistics\ZeroResultPhrase;
use Xima\XimaTypo3KesearchExtended\Statistics\ZeroResultPhraseRepository;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * Lists the searches without results of a site and language that the editor
 * may see, with the actions the editor may take.
 *
 * Phrases belong to the starting point ke_search stores them on and to the
 * pages of the plugins they were searched with: an editor needs read access to
 * both, so phrases searched in an area the editor cannot open stay hidden.
 */
final readonly class ZeroResultReport
{
    public function __construct(
        private ZeroResultPhraseRepository $repository,
        private FeatureSettings $featureSettings,
        private SiteFinder $siteFinder,
        private UriBuilder $uriBuilder,
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param array<string, mixed>|null $selectedPage page selected in the page tree, target of new keywords
     * @return list<ReportRow>
     */
    public function build(BackendUserAuthentication $user, Site $site, int $languageId, ?array $selectedPage, string $returnUrl): array
    {
        if (!$user->checkLanguageAccess($languageId)) {
            return [];
        }

        $keywordPageUid = $this->findKeywordPage($user, $site, $languageId, $selectedPage);
        $rows = [];
        foreach ($this->repository->findStartingPoints($languageId) as $startingPoint) {
            $startingPointPage = $this->readablePage($user, $site, $startingPoint);
            if ($startingPointPage === null) {
                continue;
            }
            $mayCreateSynonym = $this->mayCreateSynonym($user, $site, $languageId, $startingPointPage);
            $dismissible = $user->doesUserHaveAccess($startingPointPage, Permission::CONTENT_EDIT);
            foreach ($this->findPhrases($user, $site, $startingPoint, $languageId) as $phrase) {
                $rows[] = new ReportRow(
                    $phrase->phrase,
                    $startingPoint,
                    $phrase->searches,
                    $phrase->days,
                    $phrase->lastSearch,
                    $mayCreateSynonym ? $this->synonymUrl($phrase, $languageId, $returnUrl) : null,
                    $keywordPageUid !== null ? $this->keywordUrl($phrase, $keywordPageUid, $returnUrl) : null,
                    $dismissible,
                );
            }
        }

        return $rows;
    }

    /**
     * Only phrases the editor sees in the report can be dismissed.
     */
    public function dismiss(BackendUserAuthentication $user, Site $site, int $startingPoint, int $languageId, string $phrase): bool
    {
        $startingPointPage = $this->readablePage($user, $site, $startingPoint);
        if ($startingPointPage === null
            || !$user->checkLanguageAccess($languageId)
            || !$user->doesUserHaveAccess($startingPointPage, Permission::CONTENT_EDIT)
        ) {
            return false;
        }
        $visiblePhrases = array_map(
            static fn (ZeroResultPhrase $visiblePhrase): string => $visiblePhrase->phrase,
            $this->findPhrases($user, $site, $startingPoint, $languageId),
        );
        if (!in_array($phrase, $visiblePhrases, true)) {
            return false;
        }
        $this->repository->dismiss($startingPoint, $languageId, $phrase);

        return true;
    }

    /**
     * Searches made with a plugin outside the site or on a page the editor
     * cannot open are left out.
     *
     * @return list<ZeroResultPhrase>
     */
    private function findPhrases(BackendUserAuthentication $user, Site $site, int $startingPoint, int $languageId): array
    {
        $searchPages = array_values(array_filter(
            $this->repository->findSearchPages($startingPoint, $languageId),
            fn (int $pageId): bool => $this->readablePage($user, $site, $pageId) !== null,
        ));

        return $this->repository->find(
            $startingPoint,
            $languageId,
            $this->featureSettings->getAutocompletePhrasesMinDays($site),
            $this->featureSettings->getZeroResultsDismissDays($site),
            $searchPages,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readablePage(BackendUserAuthentication $user, Site $site, int $pageId): ?array
    {
        if (!$this->isInSite($site, $pageId)) {
            return null;
        }
        $page = BackendUtility::readPageAccess($pageId, $user->getPagePermsClause(Permission::PAGE_SHOW));

        return is_array($page) && $page !== [] ? $page : null;
    }

    private function isInSite(Site $site, int $pageId): bool
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId)->getIdentifier() === $site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $startingPointPage
     */
    private function mayCreateSynonym(BackendUserAuthentication $user, Site $site, int $languageId, array $startingPointPage): bool
    {
        return $this->featureSettings->isSynonymsEnabled($site)
            && $user->check('tables_modify', SynonymRepository::TABLE)
            && $user->doesUserHaveAccess($startingPointPage, Permission::CONTENT_EDIT)
            && ($languageId === 0 || $this->mayEditField($user, SynonymRepository::TABLE, 'sys_language_uid'));
    }

    /**
     * Keywords are stored per language, on the page or its translation.
     *
     * @param array<string, mixed>|null $selectedPage
     */
    private function findKeywordPage(BackendUserAuthentication $user, Site $site, int $languageId, ?array $selectedPage): ?int
    {
        if ($selectedPage === null
            || !$this->featureSettings->isBoostKeywordsEnabled($site)
            || (int)($selectedPage['doktype'] ?? 0) >= PageRepository::DOKTYPE_SPACER
            || !$this->isInSite($site, (int)$selectedPage['uid'])
            || !$user->check('tables_modify', 'pages')
            || !$this->mayEditField($user, 'pages', 'keywords')
            || !$user->doesUserHaveAccess($selectedPage, Permission::PAGE_EDIT)
        ) {
            return null;
        }

        $page = $languageId === 0 ? $selectedPage : $this->findTranslation((int)$selectedPage['uid'], $languageId);
        if ($page === null || (bool)($page['editlock'] ?? false)) {
            return null;
        }

        return (int)$page['uid'];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findTranslation(int $pageUid, int $languageId): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction(0));
        $page = $queryBuilder
            ->select('*')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return is_array($page) ? $page : null;
    }

    private function mayEditField(BackendUserAuthentication $user, string $table, string $field): bool
    {
        return !($GLOBALS['TCA'][$table]['columns'][$field]['exclude'] ?? false)
            || $user->check('non_exclude_fields', $table . ':' . $field);
    }

    private function synonymUrl(ZeroResultPhrase $phrase, int $languageId, string $returnUrl): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute('record_edit', [
            'edit' => [SynonymRepository::TABLE => [$phrase->startingPoint => 'new']],
            'defVals' => [SynonymRepository::TABLE => ['terms' => $phrase->phrase, 'sys_language_uid' => $languageId]],
            'returnUrl' => $returnUrl,
        ]);
    }

    private function keywordUrl(ZeroResultPhrase $phrase, int $pageUid, string $returnUrl): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute('record_edit', [
            'edit' => ['pages' => [$pageUid => 'edit']],
            'columnsOnly' => ['pages' => ['keywords']],
            KeywordPrefill::PARAMETER => $phrase->phrase,
            'returnUrl' => $returnUrl,
        ]);
    }
}
