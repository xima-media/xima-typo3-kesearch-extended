<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ZeroResults;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

#[AsController]
final readonly class ZeroResultsController
{
    public const MODULE = 'web_kesearchextended_zeroresults';
    private const LABELS = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_zero_results.xlf:';

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private ZeroResultReport $report,
        private SiteFinder $siteFinder,
        private UriBuilder $uriBuilder,
    ) {
    }

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $user = $this->getBackendUser();
        $page = $this->findSelectedPage($user, (int)($request->getQueryParams()['id'] ?? 0));
        $site = $page !== null ? $this->findSite((int)$page['uid']) : null;
        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($this->getLanguageService()->sL(self::LABELS . 'title'));
        if ($page !== null) {
            $view->getDocHeaderComponent()->setMetaInformation($page);
        }

        if ($page === null || !$site instanceof Site) {
            $view->assign('missingSite', true);
            return $view->renderResponse('ZeroResults/Index');
        }

        $languages = $site->getAvailableLanguages($user);
        $languageId = (int)($request->getQueryParams()['language'] ?? 0);
        if (!isset($languages[$languageId])) {
            $languageId = (int)array_key_first($languages);
        }
        $currentUrl = $this->moduleUrl((int)$page['uid'], $languageId);

        $view->assignMultiple([
            'page' => $page,
            'languageLinks' => count($languages) > 1 ? $this->languageLinks($languages, (int)$page['uid'], $languageId) : [],
            'rows' => $languages === [] ? [] : $this->report->build($user, $site, $languageId, $page, $currentUrl),
            'pageId' => (int)$page['uid'],
            'languageId' => $languageId,
            'dismissUrl' => (string)$this->uriBuilder->buildUriFromRoute(self::MODULE . '.dismiss'),
        ]);

        return $view->renderResponse('ZeroResults/Index');
    }

    public function dismissAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = (array)$request->getParsedBody();
        $field = static fn (string $name): string => is_scalar($body[$name] ?? null) ? (string)$body[$name] : '';
        $pageId = (int)$field('id');
        $languageId = (int)$field('language');
        $user = $this->getBackendUser();
        $site = $this->findSelectedPage($user, $pageId) !== null ? $this->findSite($pageId) : null;
        if ($site instanceof Site && isset($site->getAvailableLanguages($user)[$languageId])) {
            $this->report->dismiss($user, $site, (int)$field('startingPoint'), $languageId, $field('phrase'));
        }

        return new RedirectResponse($this->moduleUrl($pageId, $languageId));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findSelectedPage(BackendUserAuthentication $user, int $pageId): ?array
    {
        $page = $pageId > 0 ? BackendUtility::readPageAccess($pageId, $user->getPagePermsClause(Permission::PAGE_SHOW)) : false;

        return is_array($page) && $page !== [] ? $page : null;
    }

    private function findSite(int $pageId): ?Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return null;
        }
    }

    /**
     * @param array<int, SiteLanguage> $languages
     * @return list<array{title: string, url: string, active: bool}>
     */
    private function languageLinks(array $languages, int $pageId, int $languageId): array
    {
        $links = [];
        foreach ($languages as $id => $language) {
            $links[] = ['title' => $language->getTitle(), 'url' => $this->moduleUrl($pageId, $id), 'active' => $id === $languageId];
        }

        return $links;
    }

    private function moduleUrl(int $pageId, int $languageId): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute(self::MODULE, ['id' => $pageId, 'language' => $languageId]);
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
