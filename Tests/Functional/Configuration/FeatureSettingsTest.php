<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Settings\Category;
use TYPO3\CMS\Core\Settings\SettingDefinition;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Set\CategoryRegistry;
use TYPO3\CMS\Core\Site\Set\SetDefinition;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;

final class FeatureSettingsTest extends FunctionalTestCase
{
    use SearchIndexTrait;

    private const SET = 'xima/kesearch-extended';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function siteSettingsEditorShowsTheSettingsOfTheSet(): void
    {
        $site = $this->createSite('defaults', 1, []);

        // The site settings editor lists the categories of the sets of a site.
        $categories = $this->get(CategoryRegistry::class)->getCategories(...$site->getSets());
        $category = array_values(array_filter($categories, static fn (Category $category): bool => $category->key === 'kesearchExtended'))[0] ?? null;

        self::assertInstanceOf(Category::class, $category);
        $settings = array_values(array_filter($category->settings, static fn (object $setting): bool => $setting instanceof SettingDefinition));
        self::assertSame(
            [FeatureSettings::RANKING_FACTOR, FeatureSettings::SYNONYMS],
            array_map(static fn (SettingDefinition $setting): string => $setting->key, $settings)
        );
        foreach (['en', 'de'] as $language) {
            $languageService = $this->get(LanguageServiceFactory::class)->create($language);
            $labels = [$category->label];
            foreach ($settings as $setting) {
                $labels[] = $setting->label;
                $labels[] = (string)$setting->description;
            }
            foreach ($labels as $label) {
                self::assertNotSame('', $languageService->sL($label), $language . ': ' . $label);
            }
        }
        self::assertSame(
            'Ranking-Faktor',
            $this->get(LanguageServiceFactory::class)->create('de')->sL($settings[0]->label)
        );
        self::assertTrue($site->getSettings()->get(FeatureSettings::RANKING_FACTOR));
        self::assertTrue($site->getSettings()->get(FeatureSettings::SYNONYMS));
    }

    #[Test]
    public function defaultsOfTheSetApplyWithoutARequest(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        $defaults = [];
        foreach ($this->getSet()->settingsDefinitions as $setting) {
            $defaults[$setting->key] = $setting->default;
        }
        $featureSettings = new FeatureSettings();

        self::assertSame(
            [
                FeatureSettings::RANKING_FACTOR => $featureSettings->isRankingFactorEnabled(),
                FeatureSettings::SYNONYMS => $featureSettings->isSynonymsEnabled(),
            ],
            $defaults
        );
    }

    #[Test]
    public function rankingFactorCanBeSwitchedOffPerSite(): void
    {
        $this->importIndexWithRaisedFactor();
        $siteWithoutRanking = $this->createSite('without-ranking', 2, [FeatureSettings::RANKING_FACTOR => false]);
        $otherSite = $this->createSite('with-ranking', 3, []);

        $this->setRequestSite($siteWithoutRanking);
        self::assertSame(['Notebook fair', 'Shoulder bag'], array_keys($this->searchScores('notebook')));

        $this->setRequestSite($otherSite);
        self::assertSame(['Shoulder bag', 'Notebook fair'], array_keys($this->searchScores('notebook')));
    }

    #[Test]
    public function synonymsCanBeSwitchedOffPerSite(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
        $this->addSynonymGroup();
        $siteWithoutSynonyms = $this->createSite('without-synonyms', 5, [FeatureSettings::SYNONYMS => false]);
        $otherSite = $this->createSite('with-synonyms', 6, []);

        $this->setRequestSite($siteWithoutSynonyms);
        self::assertSame(['Notebook fair', 'Shoulder bag'], array_keys($this->searchScores('notebook')));

        $this->setRequestSite($otherSite);
        self::assertSame(['Library', 'Notebook fair', 'Shoulder bag'], $this->sorted(array_keys($this->searchScores('notebook'))));
    }

    #[Test]
    public function everythingSwitchedOffKeepsTheResultsOfKeSearch(): void
    {
        $this->importIndexWithRaisedFactor();
        $this->addSynonymGroup();
        $plainScores = $this->withoutExtension(fn (): array => $this->searchScores('notebook'));
        $everythingOff = [];
        foreach ($this->getSet()->settingsDefinitions as $setting) {
            self::assertSame('bool', $setting->type, $setting->key);
            $everythingOff[$setting->key] = false;
        }

        $this->setRequestSite($this->createSite('everything-off', 4, $everythingOff));

        self::assertSame(['Notebook fair', 'Shoulder bag'], array_keys($plainScores));
        self::assertSame($plainScores, $this->searchScores('notebook'));
    }

    private function importIndexWithRaisedFactor(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
        $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', [RankingField::FACTOR => '10.00'], ['uid' => 2]);
    }

    private function addSynonymGroup(): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable(SynonymRepository::TABLE)
            ->insert(SynonymRepository::TABLE, ['pid' => 20, 'terms' => "notebook\nlibrary", 'mode' => SynonymGroup::MODE_EQUIVALENT]);
    }

    /**
     * @param list<string> $titles
     * @return list<string>
     */
    private function sorted(array $titles): array
    {
        sort($titles);

        return $titles;
    }

    private function getSet(): SetDefinition
    {
        $set = $this->get(SetRegistry::class)->getSet(self::SET);
        self::assertNotNull($set);

        return $set;
    }

    /**
     * Site settings are cached by site configuration, so each test creates a site
     * of its own.
     *
     * @param array<string, mixed> $settings
     */
    private function createSite(string $identifier, int $rootPageId, array $settings): Site
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write($identifier, [
            'base' => 'https://' . $identifier . '.example.com/',
            'rootPageId' => $rootPageId,
            'dependencies' => [self::SET],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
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
