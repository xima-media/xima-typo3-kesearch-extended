<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Settings\Category;
use TYPO3\CMS\Core\Settings\SettingDefinition;
use TYPO3\CMS\Core\Site\Set\CategoryRegistry;
use TYPO3\CMS\Core\Site\Set\SetDefinition;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;

final class FeatureSettingsTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;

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
            [
                FeatureSettings::RANKING_FACTOR,
                FeatureSettings::SYNONYMS,
                FeatureSettings::SYNONYMS_ZERO_RESULT_PROPOSALS,
                FeatureSettings::PINNED_RESULTS,
                FeatureSettings::BOOST_KEYWORDS,
                FeatureSettings::BOOST_KEYWORDS_WEIGHT,
                FeatureSettings::FRESHNESS_TYPES,
                FeatureSettings::AUTOCOMPLETE,
                FeatureSettings::AUTOCOMPLETE_STARTING_POINTS,
                FeatureSettings::AUTOCOMPLETE_MIN_LENGTH,
                FeatureSettings::AUTOCOMPLETE_MAX_SUGGESTIONS,
                FeatureSettings::AUTOCOMPLETE_PHRASES,
                FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS,
                FeatureSettings::AUTOCOMPLETE_PHRASES_BLOCKLIST,
                FeatureSettings::AUTOCOMPLETE_SEMANTIC,
                FeatureSettings::SPELLING,
                FeatureSettings::HYBRID,
                FeatureSettings::HYBRID_SEMANTIC_RESULTS,
                FeatureSettings::ANSWER,
                FeatureSettings::ANSWER_MAX_QUESTION_LENGTH,
                FeatureSettings::ANSWER_STARTING_POINTS,
                FeatureSettings::ANSWER_MAX_SOURCES,
                FeatureSettings::ANSWER_MAX_SOURCE_LENGTH,
                FeatureSettings::ANSWER_SOURCE_TYPES,
                FeatureSettings::ANSWER_PROMPT,
                FeatureSettings::SEARCH_API,
                FeatureSettings::EXPORT,
                FeatureSettings::EXPORT_TOKEN_ENV,
                FeatureSettings::EXPORT_STARTING_POINTS,
                FeatureSettings::ZERO_RESULTS_DISMISS_DAYS,
                FeatureSettings::MOST_SEARCHED_STARTING_POINTS,
                FeatureSettings::MOST_SEARCHED_DAYS,
                FeatureSettings::MOST_SEARCHED_CACHE_LIFETIME,
                FeatureSettings::RELATED_STARTING_POINTS,
                FeatureSettings::RELATED_CACHE_LIFETIME,
                FeatureSettings::EXPECTATIONS_STARTING_POINTS,
                FeatureSettings::STORAGE_PID,
            ],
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
        self::assertFalse($site->getSettings()->get(FeatureSettings::BOOST_KEYWORDS));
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
                FeatureSettings::SYNONYMS_ZERO_RESULT_PROPOSALS => $featureSettings->isZeroResultProposalsEnabled(),
                FeatureSettings::PINNED_RESULTS => $featureSettings->isPinnedResultsEnabled(),
                FeatureSettings::BOOST_KEYWORDS => $featureSettings->isBoostKeywordsEnabled(),
                FeatureSettings::BOOST_KEYWORDS_WEIGHT => $featureSettings->getBoostKeywordsWeight(),
                FeatureSettings::FRESHNESS_TYPES => $featureSettings->getFreshnessTypes(),
                FeatureSettings::AUTOCOMPLETE => $featureSettings->isAutocompleteEnabled(),
                FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => implode(',', $featureSettings->getAutocompleteStartingPoints()),
                FeatureSettings::AUTOCOMPLETE_MIN_LENGTH => $featureSettings->getAutocompleteMinLength(),
                FeatureSettings::AUTOCOMPLETE_MAX_SUGGESTIONS => $featureSettings->getAutocompleteMaxSuggestions(),
                FeatureSettings::AUTOCOMPLETE_PHRASES => $featureSettings->isAutocompletePhrasesEnabled(),
                FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => $featureSettings->getAutocompletePhrasesMinDays(),
                FeatureSettings::AUTOCOMPLETE_PHRASES_BLOCKLIST => $featureSettings->getAutocompletePhrasesBlocklist(),
                FeatureSettings::AUTOCOMPLETE_SEMANTIC => $featureSettings->isAutocompleteSemanticEnabled(),
                FeatureSettings::SPELLING => $featureSettings->isSpellingEnabled(),
                FeatureSettings::HYBRID => $featureSettings->isHybridEnabled(),
                FeatureSettings::HYBRID_SEMANTIC_RESULTS => $featureSettings->getHybridSemanticResults(),
                FeatureSettings::ANSWER => $featureSettings->isAnswerEnabled(),
                FeatureSettings::ANSWER_MAX_QUESTION_LENGTH => $featureSettings->getAnswerMaxQuestionLength(),
                FeatureSettings::ANSWER_STARTING_POINTS => implode(',', $featureSettings->getAnswerStartingPoints()),
                FeatureSettings::ANSWER_MAX_SOURCES => $featureSettings->getAnswerMaxSources(),
                FeatureSettings::ANSWER_MAX_SOURCE_LENGTH => $featureSettings->getAnswerMaxSourceLength(),
                FeatureSettings::ANSWER_SOURCE_TYPES => implode(',', $featureSettings->getAnswerSourceTypes()),
                FeatureSettings::ANSWER_PROMPT => $featureSettings->getAnswerPrompt(),
                FeatureSettings::SEARCH_API => $featureSettings->isSearchApiEnabled(),
                FeatureSettings::EXPORT => $featureSettings->isExportEnabled(),
                FeatureSettings::EXPORT_TOKEN_ENV => $featureSettings->getExportTokenEnv(),
                FeatureSettings::EXPORT_STARTING_POINTS => implode(',', $featureSettings->getExportStartingPoints()),
                FeatureSettings::ZERO_RESULTS_DISMISS_DAYS => $featureSettings->getZeroResultsDismissDays(),
                FeatureSettings::MOST_SEARCHED_STARTING_POINTS => implode(',', $featureSettings->getMostSearchedStartingPoints()),
                FeatureSettings::MOST_SEARCHED_DAYS => $featureSettings->getMostSearchedDays(),
                FeatureSettings::MOST_SEARCHED_CACHE_LIFETIME => $featureSettings->getMostSearchedCacheLifetime(),
                FeatureSettings::RELATED_STARTING_POINTS => implode(',', $featureSettings->getRelatedStartingPoints()),
                FeatureSettings::RELATED_CACHE_LIFETIME => $featureSettings->getRelatedCacheLifetime(),
                FeatureSettings::EXPECTATIONS_STARTING_POINTS => implode(',', $featureSettings->getExpectationsStartingPoints()),
                FeatureSettings::STORAGE_PID => $featureSettings->getStoragePid(),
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
        $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', [RankingField::KEYWORDS => 'notebook'], ['uid' => 4]);
        $plainScores = $this->withoutExtension(fn (): array => $this->searchScores('notebook'));
        $everythingOff = [];
        foreach ($this->getSet()->settingsDefinitions as $setting) {
            if (str_ends_with($setting->key, '.enabled')) {
                self::assertSame('bool', $setting->type, $setting->key);
                $everythingOff[$setting->key] = false;
            }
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
}
