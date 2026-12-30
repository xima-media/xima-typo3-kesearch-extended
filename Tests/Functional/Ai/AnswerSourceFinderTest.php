<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete\AutocompleteSiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion\RestrictedContentTrait;

/**
 * Every question matches the titles of all index records of
 * Tests/Functional/Fixtures/autocomplete.csv, so a missing restriction puts the
 * record into the sources.
 */
final class AnswerSourceFinderTest extends FunctionalTestCase
{
    use AnswerSourcesTrait;
    use AutocompleteSiteTrait;
    use RestrictedContentTrait;

    private const BASE = 'https://autocomplete.example.com/';
    private const OTHER_BASE = 'https://other.example.com/';

    private const QUESTION = 'Where is the notebook fair?';

    private const PUBLIC_TITLES = ['Notebook bag', 'Notebook fair', 'Notebook fair', 'Notebook guide', 'Notebook stand', 'Travel notebook'];

    protected array $testExtensionsToLoad = [
        'georgringer/news',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/answer_sources_probe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/autocomplete.csv');
        $this->writeSite('other', 50, self::OTHER_BASE, [
            FeatureSettings::ANSWER_STARTING_POINTS => '60,20',
            FeatureSettings::ANSWER_MAX_SOURCES => 20,
        ]);
    }

    #[Test]
    public function protectedScheduledAndExpiredRecordsAreNoSources(): void
    {
        $this->writeAnswerSite();

        $sources = $this->sources(self::BASE, self::QUESTION);
        $titles = array_column($sources, 'title');
        sort($titles);

        self::assertSame(self::PUBLIC_TITLES, $titles);
        self::assertContains(['title' => 'Notebook bag', 'url' => self::BASE . 'bag', 'content' => ''], $sources);
    }

    #[Test]
    public function membersGetTheRecordsOfTheirGroup(): void
    {
        $this->writeAnswerSite();

        self::assertContains('Notebook members', $this->sortedTitles(self::BASE, self::QUESTION, (new InternalRequestContext())->withFrontendUserId(1)));
    }

    #[Test]
    public function pagesOfFoldersWithRestrictedContentAreNoSources(): void
    {
        $this->insertContentElementAndNews();
        $this->includeRestrictedContent();
        $this->writeAnswerSite();
        $member = (new InternalRequestContext())->withFrontendUserId(1);

        self::assertSame(['Notebook element', 'Notebook news'], $this->sortedTitles(self::BASE, self::QUESTION));
        self::assertSame(['Notebook element', 'Notebook news'], $this->sortedTitles(self::BASE, self::QUESTION, $member));

        $this->writeAnswerSite([FeatureSettings::ANSWER_MAX_SOURCES => 1]);
        self::assertCount(1, $this->sources(self::BASE, self::QUESTION), 'Left out pages take no place of other records');

        $this->writeAnswerSite();
        $this->excludeRestrictedContentAgain(10);
        self::assertSame(['Notebook bag', 'Notebook element', 'Notebook news'], $this->sortedTitles(self::BASE, self::QUESTION));
    }

    #[Test]
    public function recordsOfPagesRestrictedSinceTheLastIndexingAreNoSources(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['fe_group' => '1'], ['uid' => 10]);
        $this->writeAnswerSite();

        self::assertNotContains('Notebook bag', $this->sortedTitles(self::BASE, self::QUESTION));
        self::assertContains('Notebook bag', $this->sortedTitles(self::BASE, self::QUESTION, (new InternalRequestContext())->withFrontendUserId(1)));
    }

    #[Test]
    public function onlyRecordsOfTheSourceTypesAreSources(): void
    {
        $this->insertContentElementAndNews();
        $index = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        $index->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Notebook address', 'type' => 'tt_address:staff', 'targetpid' => 3]);
        $index->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Notebook other case', 'type' => 'TT_ADDRESS', 'targetpid' => 3]);

        $this->writeAnswerSite();
        self::assertSame(
            ['Notebook bag', 'Notebook element', 'Notebook fair', 'Notebook fair', 'Notebook guide', 'Notebook news', 'Notebook stand', 'Travel notebook'],
            $this->sortedTitles(self::BASE, self::QUESTION),
        );

        $this->writeAnswerSite([FeatureSettings::ANSWER_SOURCE_TYPES => 'page,news,tt_address']);
        $titles = $this->sortedTitles(self::BASE, self::QUESTION);
        self::assertContains('Notebook news', $titles);
        self::assertContains('Notebook address', $titles);
        self::assertNotContains('Notebook other case', $titles);
        self::assertNotContains('Notebook element', $titles);
    }

    /**
     * @return array<string, array{string, string, array<string, int|string>}>
     */
    public static function restrictionsSinceTheLastIndexing(): array
    {
        $restrictions = [
            'hidden' => ['hidden' => 1],
            'deleted' => ['deleted' => 1],
            'protected' => ['fe_group' => '1'],
            'scheduled' => ['starttime' => 2000000000],
            'expired' => ['endtime' => 946684800],
        ];
        $cases = [];
        foreach (['tt_content' => 'Notebook element', 'tx_news_domain_model_news' => 'Notebook news'] as $table => $title) {
            foreach ($restrictions as $name => $fields) {
                $cases[$title . ' ' . $name] = [$table, $title, $fields];
            }
        }

        return $cases;
    }

    /**
     * @param array<string, int|string> $fields
     */
    #[Test]
    #[DataProvider('restrictionsSinceTheLastIndexing')]
    public function contentElementsAndNewsRestrictedSinceTheLastIndexingAreNoSources(string $table, string $title, array $fields): void
    {
        $this->insertContentElementAndNews();
        $this->writeAnswerSite();
        self::assertContains($title, $this->sortedTitles(self::BASE, self::QUESTION));

        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $fields, ['uid' => 1]);

        self::assertNotContains($title, $this->sortedTitles(self::BASE, self::QUESTION));
    }

    #[Test]
    public function contentElementsMovedOrOnPagesRestrictedSinceTheLastIndexingAreNoSources(): void
    {
        $this->insertContentElementAndNews();
        $this->writeAnswerSite();
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['pid' => 5], ['uid' => 1]);

        self::assertNotContains('Notebook element', $this->sortedTitles(self::BASE, self::QUESTION));

        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['pid' => 3], ['uid' => 1]);
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['fe_group' => '1'], ['uid' => 3]);

        self::assertNotContains('Notebook element', $this->sortedTitles(self::BASE, self::QUESTION));
        self::assertContains('Notebook element', $this->sortedTitles(self::BASE, self::QUESTION, (new InternalRequestContext())->withFrontendUserId(1)));
    }

    /**
     * @return array<string, array{array<int, array<string, int|string>>, bool, bool}>
     */
    public static function pageRestrictionsSinceTheLastIndexing(): array
    {
        $parent = ['uid' => 30, 'pid' => 1, 'title' => 'Club', 'slug' => '/club', 'doktype' => 1];

        return [
            'protected page' => [[3 => ['fe_group' => '1'], 10 => ['fe_group' => '1']], false, true],
            'deleted page' => [[3 => ['deleted' => 1], 10 => ['deleted' => 1]], false, false],
            'protected parent extending to subpages' => [[30 => $parent + ['fe_group' => '1', 'extendToSubpages' => 1]], false, true],
            'hidden parent extending to subpages' => [[30 => $parent + ['hidden' => 1, 'extendToSubpages' => 1]], false, false],
            'expired parent extending to subpages' => [[30 => $parent + ['endtime' => 946684800, 'extendToSubpages' => 1]], false, false],
            'protected parent' => [[30 => $parent + ['fe_group' => '1']], true, true],
        ];
    }

    /**
     * Links to protected pages are built, so only the live check keeps them
     * out of the sources.
     *
     * @param array<int, array<string, int|string>> $pages changed pages, a new page becomes the parent of pages 3 and 10
     */
    #[Test]
    #[DataProvider('pageRestrictionsSinceTheLastIndexing')]
    public function pagesRestrictedSinceTheLastIndexingAreNoSourcesEvenIfLinked(array $pages, bool $visitorsSee, bool $membersSee): void
    {
        $this->insertContentElementAndNews();
        $this->writeAnswerSite();
        file_put_contents(Environment::getConfigPath() . '/sites/autocomplete/setup.typoscript', "config.typolinkLinkAccessRestrictedPages = NONE\n", FILE_APPEND);
        $onPages = ['Notebook bag', 'Notebook element', 'Notebook fair', 'Notebook news'];
        $member = (new InternalRequestContext())->withFrontendUserId(1);
        self::assertSame($onPages, $this->titlesAmong($onPages));

        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        foreach ($pages as $uid => $fields) {
            if (isset($fields['uid'])) {
                $connection->insert('pages', $fields);
                $connection->update('pages', ['pid' => $uid], ['uid' => 3]);
                $connection->update('pages', ['pid' => $uid], ['uid' => 10]);
            } else {
                $connection->update('pages', $fields, ['uid' => $uid]);
            }
        }
        $this->get(CacheManager::class)->flushCaches();

        self::assertSame($visitorsSee ? $onPages : [], $this->titlesAmong($onPages));
        self::assertSame($membersSee ? $onPages : [], $this->titlesAmong($onPages, $member));
    }

    /**
     * @return array<string, array{array<string, int>}>
     */
    public static function translationRestrictionsSinceTheLastIndexing(): array
    {
        return [
            'hidden' => [['hidden' => 1]],
            'deleted' => [['deleted' => 1]],
            'scheduled' => [['starttime' => 2000000000]],
        ];
    }

    /**
     * @param array<string, int> $fields
     */
    #[Test]
    #[DataProvider('translationRestrictionsSinceTheLastIndexing')]
    public function rowsOfPageTranslationsRestrictedSinceTheLastIndexingAreNoSources(array $fields): void
    {
        $this->writeAnswerSite();
        self::assertSame(['Notebook guide', 'Notebook-Messe'], $this->sortedTitles(self::BASE . 'de/', self::QUESTION));

        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', $fields, ['uid' => 103]);

        self::assertSame(['Notebook guide'], $this->sortedTitles(self::BASE . 'de/', self::QUESTION));
        self::assertContains('Notebook fair', $this->sortedTitles(self::BASE, self::QUESTION));
    }

    #[Test]
    public function membersGetTheContentElementsAndNewsOfTheirGroup(): void
    {
        $this->insertContentElementAndNews();
        foreach (['tt_content', 'tx_news_domain_model_news'] as $table) {
            $this->getConnectionPool()->getConnectionForTable($table)->update($table, ['fe_group' => '1'], ['uid' => 1]);
        }
        $this->writeAnswerSite();

        $titles = $this->sortedTitles(self::BASE, self::QUESTION, (new InternalRequestContext())->withFrontendUserId(1));
        self::assertContains('Notebook element', $titles);
        self::assertContains('Notebook news', $titles);
    }

    #[Test]
    public function translationsOfAHiddenContentElementOrNewsAreNoSources(): void
    {
        $this->insertContentElementAndNews();
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 2,
            'pid' => 3,
            'CType' => 'text',
            'header' => 'Notebook-Element',
            'sys_language_uid' => 1,
            'l18n_parent' => 1,
        ]);
        $this->getConnectionPool()->getConnectionForTable('tx_news_domain_model_news')->insert('tx_news_domain_model_news', [
            'uid' => 2,
            'pid' => 20,
            'title' => 'Notebook-Neuigkeit',
            'sys_language_uid' => 1,
            'l10n_parent' => 1,
        ]);
        $index = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        $index->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Notebook-Element', 'type' => 'content', 'targetpid' => '3#c2', 'language' => 1]);
        $index->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Notebook-Neuigkeit', 'type' => 'news', 'targetpid' => 3, 'orig_uid' => 2, 'language' => 1]);
        $this->writeAnswerSite();
        self::assertSame(
            ['Notebook guide', 'Notebook-Element', 'Notebook-Messe', 'Notebook-Neuigkeit'],
            $this->sortedTitles(self::BASE . 'de/', self::QUESTION),
        );

        foreach (['tt_content', 'tx_news_domain_model_news'] as $table) {
            $this->getConnectionPool()->getConnectionForTable($table)->update($table, ['hidden' => 1], ['uid' => 1]);
        }

        self::assertSame(['Notebook guide', 'Notebook-Messe'], $this->sortedTitles(self::BASE . 'de/', self::QUESTION));
    }

    #[Test]
    public function recordsOfAnotherLanguageAreNoSources(): void
    {
        $this->writeAnswerSite();

        self::assertSame(['Notebook guide', 'Notebook-Messe'], $this->sortedTitles(self::BASE . 'de/', self::QUESTION));
    }

    #[Test]
    public function startingPointsOutsideTheSiteAreIgnored(): void
    {
        $this->writeAnswerSite([FeatureSettings::ANSWER_STARTING_POINTS => '20,60,999']);

        self::assertSame(self::PUBLIC_TITLES, $this->sortedTitles(self::BASE, self::QUESTION));
        self::assertSame(['Notebook repair'], $this->sortedTitles(self::OTHER_BASE, self::QUESTION));
    }

    #[Test]
    public function withoutStartingPointsThereAreNoSources(): void
    {
        $this->writeAnswerSite([FeatureSettings::ANSWER_STARTING_POINTS => '']);

        self::assertSame([], $this->sources(self::BASE, self::QUESTION));
    }

    #[Test]
    public function aQuestionWithoutASearchWordHasNoSources(): void
    {
        $this->writeAnswerSite();

        self::assertSame([], $this->sources(self::BASE, 'Is it so?'));
    }

    #[Test]
    public function aShortSynonymTermHasSources(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_ximatypo3kesearchextended_synonym')
            ->insert('tx_ximatypo3kesearchextended_synonym', ['pid' => 20, 'terms' => "nb\nnotebook", 'mode' => 'equivalent']);
        $this->writeAnswerSite([FeatureSettings::SYNONYMS => true]);

        self::assertSame(self::PUBLIC_TITLES, $this->sortedTitles(self::BASE, 'nb'));
    }

    #[Test]
    public function theSettingsLimitTheNumberAndLengthOfTheSources(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')
            ->executeStatement("UPDATE tx_kesearch_index SET content = 'Opens daily at nine'");
        $this->writeAnswerSite([FeatureSettings::ANSWER_MAX_SOURCES => 2, FeatureSettings::ANSWER_MAX_SOURCE_LENGTH => 5]);

        $sources = $this->sources(self::BASE, self::QUESTION);

        self::assertCount(2, $sources);
        self::assertSame(['Opens', 'Opens'], array_column($sources, 'content'));
    }

    /**
     * @param list<string> $titles
     * @return list<string> the titles among the sources of the question
     */
    private function titlesAmong(array $titles, ?InternalRequestContext $context = null): array
    {
        return array_values(array_intersect($titles, $this->sortedTitles(self::BASE, self::QUESTION, $context)));
    }

    /**
     * A visible content element on page 3 and a visible news item, each with
     * its index row.
     */
    private function insertContentElementAndNews(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 1,
            'pid' => 3,
            'CType' => 'text',
            'header' => 'Notebook element',
        ]);
        $this->getConnectionPool()->getConnectionForTable('tx_news_domain_model_news')->insert('tx_news_domain_model_news', [
            'uid' => 1,
            'pid' => 20,
            'title' => 'Notebook news',
        ]);
        $index = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        $index->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Notebook element', 'type' => 'content', 'targetpid' => '3#c1']);
        $index->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Notebook news', 'type' => 'news', 'targetpid' => 3, 'orig_uid' => 1]);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeAnswerSite(array $settings = []): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, $settings + [
            FeatureSettings::ANSWER_STARTING_POINTS => '20,60',
            FeatureSettings::ANSWER_MAX_SOURCES => 20,
        ]);
    }
}
