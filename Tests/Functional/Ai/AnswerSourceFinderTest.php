<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete\AutocompleteSiteTrait;

/**
 * Every question matches the titles of all index records of
 * Tests/Functional/Fixtures/autocomplete.csv, so a missing restriction puts the
 * record into the sources.
 */
final class AnswerSourceFinderTest extends FunctionalTestCase
{
    use AnswerSourcesTrait;
    use AutocompleteSiteTrait;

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
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->insert('tx_kesearch_index', [
            'pid' => 20,
            'title' => 'Notebook address',
            'type' => 'tt_address',
            'targetpid' => 3,
        ]);

        $this->writeAnswerSite();
        self::assertSame(
            ['Notebook bag', 'Notebook element', 'Notebook fair', 'Notebook fair', 'Notebook guide', 'Notebook news', 'Notebook stand', 'Travel notebook'],
            $this->sortedTitles(self::BASE, self::QUESTION),
        );

        $this->writeAnswerSite([FeatureSettings::ANSWER_SOURCE_TYPES => 'page,news,tt_address']);
        $titles = $this->sortedTitles(self::BASE, self::QUESTION);
        self::assertContains('Notebook news', $titles);
        self::assertContains('Notebook address', $titles);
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
