<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Quality;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScriptFactory;
use TYPO3\CMS\Core\TypoScript\IncludeTree\SysTemplateRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * The TypoScript of the root page of a site outside of a frontend request. It
 * can override the configuration of ke_search, like the minimum word length.
 *
 * @internal
 */
final readonly class SiteTypoScript
{
    public function __construct(
        private SysTemplateRepository $sysTemplateRepository,
        private FrontendTypoScriptFactory $frontendTypoScriptFactory,
        #[Autowire(service: 'cache.typoscript')]
        private PhpFrontend $typoScriptCache,
    ) {
    }

    public function load(Site $site, ServerRequestInterface $request): FrontendTypoScript
    {
        $rootLine = GeneralUtility::makeInstance(RootlineUtility::class, $site->getRootPageId())->get();
        $templateRootLine = $site->isTypoScriptRoot()
            ? array_filter($rootLine, static fn (array $page): bool => (int)$page['uid'] === $site->getRootPageId())
            : $rootLine;
        $templates = $this->sysTemplateRepository->getSysTemplateRowsByRootline($templateRootLine, $request);
        $conditionVariables = [
            'request' => $request,
            'pageId' => $site->getRootPageId(),
            'page' => $rootLine[array_key_first($rootLine)] ?? [],
            'fullRootLine' => $rootLine,
            'site' => $site,
        ];
        $typoScript = $this->frontendTypoScriptFactory->createSettingsAndSetupConditions($site, $templates, $conditionVariables, $this->typoScriptCache);

        return $this->frontendTypoScriptFactory->createSetupConfigOrFullSetup(true, $typoScript, $site, $templates, $conditionVariables, '0', $this->typoScriptCache, null);
    }
}
