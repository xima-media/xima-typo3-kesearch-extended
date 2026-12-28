<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\ArrayUtility;

/**
 * Creates sites with the set of this extension and makes them the site of the
 * current request, which the feature settings are read from.
 */
trait SiteTrait
{
    /**
     * Site settings are cached by site configuration, so each test creates a site
     * of its own.
     *
     * @param array<string, mixed> $settings
     * @param list<string> $sets further sets of the site
     * @param list<array<string, mixed>> $languages languages of the site
     */
    private function createSite(string $identifier, int $rootPageId, array $settings, array $sets = [], array $languages = []): Site
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write($identifier, [
            'base' => 'https://' . $identifier . '.example.com/',
            'rootPageId' => $rootPageId,
            'dependencies' => ['xima/kesearch-extended', ...$sets],
            'languages' => $languages !== [] ? $languages : [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $settingsTree = [];
        foreach ($settings as $path => $value) {
            $settingsTree = ArrayUtility::setValueByPath($settingsTree, $path, $value, '.');
        }
        $siteWriter->writeSettings($identifier, $settingsTree);

        return $this->get(SiteFinder::class)->getSiteByIdentifier($identifier);
    }

    private function setRequestSite(Site $site): void
    {
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setSetupArray([]);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest($site->getBase()))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('site', $site)
            ->withAttribute('frontend.typoscript', $typoScript);
    }
}
