<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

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
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        $connection->insert('tx_kesearch_index', [
            'pid' => 20,
            'title' => 'Notebook news',
            'type' => 'news',
            'targetpid' => 3,
        ]);
        $connection->insert('tx_kesearch_index', [
            'pid' => 20,
            'title' => 'Notebook element',
            'type' => 'content',
            'targetpid' => '3#c1',
        ]);

        $this->writeAnswerSite();
        self::assertSame(self::PUBLIC_TITLES, $this->sortedTitles(self::BASE, self::QUESTION));

        $this->writeAnswerSite([FeatureSettings::ANSWER_SOURCE_TYPES => 'page,news']);
        $titles = $this->sortedTitles(self::BASE, self::QUESTION);
        self::assertContains('Notebook news', $titles);
        self::assertNotContains('Notebook element', $titles);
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
