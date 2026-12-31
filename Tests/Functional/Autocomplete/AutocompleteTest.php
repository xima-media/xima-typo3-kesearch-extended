<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Autocomplete\AutocompleteMiddleware;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Statistics\SearchStatisticsTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion\RestrictedContentTrait;

final class AutocompleteTest extends FunctionalTestCase
{
    use AutocompleteSiteTrait;
    use RestrictedContentTrait;
    use SearchStatisticsTrait;

    private const BASE = 'https://autocomplete.example.com/';
    private const OTHER_BASE = 'https://other.example.com/';

    private const ENABLED = [
        FeatureSettings::AUTOCOMPLETE => true,
        FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '20',
    ];

    private const PHRASES_ENABLED = self::ENABLED + [FeatureSettings::AUTOCOMPLETE_PHRASES => true];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected array $configurationToUseInTestInstance = [
        'FE' => [
            'cacheHash' => [
                'enforceValidation' => true,
            ],
        ],
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'pages' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->get(CacheManager::class)->getCache('pages')->flush();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/autocomplete.csv');
        $this->writeSite('other', 50, self::OTHER_BASE, [
            FeatureSettings::AUTOCOMPLETE => true,
            FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '60',
        ]);
    }

    #[Test]
    public function suggestsTitlesWithLinksFromTheStartingPointsOfTheSite(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(
            [
                ['title' => 'Notebook bag', 'type' => 'page', 'url' => self::BASE . 'bag', 'pinned' => false],
                ['title' => 'Notebook fair', 'type' => 'page', 'url' => self::BASE . 'fair', 'pinned' => false],
                ['title' => 'Notebook guide', 'type' => 'page', 'url' => self::BASE . 'guide', 'pinned' => false],
                ['title' => 'Notebook stand', 'type' => 'page', 'url' => self::BASE . 'stand', 'pinned' => false],
                ['title' => 'Travel notebook', 'type' => 'page', 'url' => self::BASE . 'travel-notebook', 'pinned' => false],
            ],
            $this->suggest(self::BASE . 'search', 'note')
        );
        self::assertSame(['Notebook repair'], $this->titles(self::OTHER_BASE, 'note'));
    }

    #[Test]
    public function pagesOfFoldersWithRestrictedContentAllowNoPhrase(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED);
        $this->includeRestrictedContent();

        self::assertSame([], $this->phrases(self::BASE, 'note'));

        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')
            ->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Notebook guide', 'type' => 'news', 'targetpid' => 8, 'fe_group' => '']);
        self::assertSame(['notebook guide'], $this->phrases(self::BASE, 'note'));

        $this->excludeRestrictedContentAgain(1);
        self::assertSame(['notebook fair', 'notebook guide'], $this->phrases(self::BASE, 'note'));
    }

    #[Test]
    public function suggestsTitlesOfTheRequestedLanguage(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(
            [
                ['title' => 'Notebook-Messe', 'type' => 'page', 'url' => self::BASE . 'de/notebook-messe', 'pinned' => false],
                ['title' => 'Notebook guide', 'type' => 'page', 'url' => self::BASE . 'de/notebook-ratgeber', 'pinned' => false],
            ],
            $this->suggest(self::BASE . 'de/suche', 'note')
        );
    }

    #[Test]
    public function suggestsPinnedResultsFirstAndOnce(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);
        $index = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        $pages = array_map(
            static fn (string $title): string => 'pages_' . $index->select(['targetpid'], 'tx_kesearch_index', ['title' => $title])->fetchOne(),
            ['Travel notebook', 'Notebook members']
        );
        $this->getConnectionPool()->getConnectionForTable(PinnedResultRepository::TABLE)
            ->insert(PinnedResultRepository::TABLE, ['pid' => 20, 'phrases' => 'note', 'records' => implode(',', $pages)]);

        $suggestions = $this->suggest(self::BASE, 'Note');

        self::assertSame(
            ['title' => 'Travel notebook', 'type' => 'page', 'url' => self::BASE . 'travel-notebook', 'pinned' => true],
            $suggestions[0]
        );
        $titles = array_column($suggestions, 'title');
        self::assertSame(array_unique($titles), $titles);
        self::assertNotContains('Notebook members', $titles);
        self::assertSame([true], array_values(array_filter(array_column($suggestions, 'pinned'))));
    }

    #[Test]
    public function suggestsProtectedTitlesOnlyToMembersOfTheGroup(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertNotContains('Notebook members', $this->titles(self::BASE, 'note'));
        self::assertContains('Notebook members', $this->titles(self::BASE, 'note', (new InternalRequestContext())->withFrontendUserId(1)));
    }

    #[Test]
    public function skipsTitlesOutsideTheirStartAndEndTime(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        $titles = $this->titles(self::BASE, 'note');

        self::assertNotContains('Notebook preview', $titles);
        self::assertNotContains('Notebook archive', $titles);
    }

    #[Test]
    public function suggestsNothingWithoutStartingPoints(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, [FeatureSettings::AUTOCOMPLETE => true]);

        self::assertSame([], $this->suggest(self::BASE, 'note'));
    }

    #[Test]
    public function limitsTheInputAndTheNumberOfSuggestions(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED + [
            FeatureSettings::AUTOCOMPLETE_MIN_LENGTH => 4,
            FeatureSettings::AUTOCOMPLETE_MAX_SUGGESTIONS => 2,
        ]);

        self::assertSame([], $this->titles(self::BASE, 'not'));
        self::assertSame(['Notebook bag', 'Notebook fair'], $this->titles(self::BASE, 'note'));
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->update('tx_kesearch_index', ['title' => str_repeat('n', 120)], ['uid' => 9]);
        self::assertSame([str_repeat('n', 120)], $this->titles(self::BASE, str_repeat('n', 100)));
        self::assertSame([], $this->titles(self::BASE, str_repeat('n', 101)));
    }

    #[Test]
    public function capsTheNumberOfSuggestionsOfTheSiteSettings(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED + [FeatureSettings::AUTOCOMPLETE_MAX_SUGGESTIONS => 1000]);
        for ($number = 1; $number <= 60; $number++) {
            $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->insert('tx_kesearch_index', [
                'pid' => 20,
                'title' => 'Notebook ' . $number,
                'type' => 'page',
                'targetpid' => 3,
            ]);
        }

        self::assertCount(50, $this->suggest(self::BASE, 'note'));
    }

    #[Test]
    public function suggestsOnACachedPage(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);
        $this->executeFrontendSubRequest(new InternalRequest(self::BASE . 'search'));
        self::assertCount(1, $this->getConnectionPool()->getConnectionForTable('cache_pages')->select(['id'], 'cache_pages')->fetchAllAssociative());

        self::assertSame('https://autocomplete.example.com/fair', $this->suggest(self::BASE . 'search', 'notebook fair')[0]['url'] ?? '');
    }

    #[Test]
    public function rendersThePageWhenAutocompleteIsSwitchedOff(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, [FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '20']);

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE))->withQueryParameter(AutocompleteMiddleware::PARAMETER, 'note')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('page content', (string)$response->getBody());
    }

    #[Test]
    public function suggestsNoSearchPhrasesByDefault(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame([], $this->phrases(self::BASE, 'note'));
    }

    #[Test]
    public function suggestsPhrasesSearchedOnSeveralDaysWithAPublicResult(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED);

        self::assertSame(['notebook bag', 'notebook fair', 'notebook guide'], $this->phrases(self::BASE, 'note'));
        self::assertSame(['notebook-messe'], $this->phrases(self::BASE . 'de/', 'note'));
        self::assertSame(['notebook fair'], $this->phrases(self::BASE, 'Notebook F'));
    }

    #[Test]
    public function suggestsPhrasesOnlyFromTheStartingPointsOfTheSite(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED);
        $this->writeSite('other', 50, self::OTHER_BASE, [
            FeatureSettings::AUTOCOMPLETE => true,
            FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '60',
            FeatureSettings::AUTOCOMPLETE_PHRASES => true,
        ]);

        self::assertNotContains('notebook repair', $this->phrases(self::BASE, 'note'));
        self::assertSame(['notebook repair'], $this->phrases(self::OTHER_BASE, 'note'));
    }

    #[Test]
    public function neverSuggestsAPhraseOfASingleVisit(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED + [FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => 1]);

        self::assertNotContains('notebook stand', $this->phrases(self::BASE, 'note'));
    }

    #[Test]
    public function suggestsPhrasesFromTheMinimumNumberOfDays(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED + [FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => 4]);

        self::assertSame(['notebook bag'], $this->phrases(self::BASE, 'note'));
    }

    #[Test]
    public function neverSuggestsAPhraseWithoutAPublicResult(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED);

        $member = (new InternalRequestContext())->withFrontendUserId(1);
        self::assertNotContains('notebook members', $this->phrases(self::BASE, 'note', $member));
        self::assertNotContains('notebook preview', $this->phrases(self::BASE, 'note'));
        self::assertNotContains('notebook secret', $this->phrases(self::BASE, 'note'));
        self::assertNotContains('notebook.secret', $this->phrases(self::BASE, 'note'));
    }

    #[Test]
    public function shortWordsOfAPhraseHaveToOccurInTheSamePublicRecord(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED);
        $index = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        foreach ([
            ['title' => 'Day of the open door', 'content' => 'In our house', 'fe_group' => ''],
            ['title' => 'Open door', 'content' => 'With Li', 'fe_group' => '1'],
            ['title' => 'Notes', 'content' => 'About XY', 'fe_group' => ''],
        ] as $record) {
            $index->insert('tx_kesearch_index', $record + ['pid' => 20, 'type' => 'page', 'targetpid' => 3]);
        }
        // "ou" is only part of a word, "li" is in a restricted record, "xy" in another one
        foreach (['open door of the day', 'open door in our house', 'open door ou', 'open door li', 'open door xy'] as $phrase) {
            $this->searchOnDays($phrase, [1, 2, 9]);
        }

        self::assertSame(['open door in our house', 'open door of the day'], $this->phrases(self::BASE, 'open'));
    }

    #[Test]
    public function accentsAsCombiningMarksBelongToTheirWord(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED);
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')
            ->insert('tx_kesearch_index', ['pid' => 20, 'title' => "Museum de\u{301}butant e\u{301}te\u{301}", 'type' => 'page', 'targetpid' => 3, 'fe_group' => '']);
        foreach (['museum de', "museum de\u{301}butant", 'museum été'] as $phrase) {
            $this->searchOnDays($phrase, [1, 2, 9]);
        }

        self::assertEqualsCanonicalizing(["museum de\u{301}butant", 'museum été'], $this->phrases(self::BASE, 'museum'));
    }

    #[Test]
    public function shortWordsAreFoundInEveryMixOfComposedAndCombiningAccents(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED);
        $index = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        // Every record has a long word of its own, so that each phrase can only be found in one of them
        foreach ([
            ['museuma', 'été', "éte\u{301}"],
            ['museumb', 'été', "e\u{301}té"],
            ['museumc', 'bế', "bê\u{301}"],
            ['museumd', 'bậc', "bâ\u{323}c"],
            ['museume', 'bậc', "bạ\u{302}c"],
            ['museumf', 'été', 'éte'],
            ['museumg', 'bế', "bé\u{302}"],
            ['museumh', 'été', "éte\u{301}s"],
            ['museumi', 'bậc', "ba\u{302}\u{323}c"],
            ['museumj', "\u{921}\u{93C}", "\u{95C}"],
        ] as [$longWord, $typedWord, $indexedWord]) {
            $index->insert('tx_kesearch_index', ['pid' => 20, 'title' => $longWord . ' ' . $indexedWord, 'type' => 'page', 'targetpid' => 3, 'fe_group' => '']);
            $this->searchOnDays($longWord . ' ' . $typedWord, [1, 2, 9]);
        }

        self::assertEqualsCanonicalizing(
            ['museuma été', 'museumb été', 'museumc bế', 'museumd bậc', 'museume bậc', 'museumi bậc', "museumj \u{921}\u{93C}"],
            $this->phrases(self::BASE, 'museum'),
        );
    }

    #[Test]
    public function neverSuggestsBlockedPhrases(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED + [FeatureSettings::AUTOCOMPLETE_PHRASES_BLOCKLIST => ['Guide', 'bag of']]);

        self::assertSame(['notebook bag', 'notebook fair'], $this->phrases(self::BASE, 'note'));
    }

    #[Test]
    public function limitsTheNumberOfPhrases(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::PHRASES_ENABLED + [FeatureSettings::AUTOCOMPLETE_MAX_SUGGESTIONS => 1]);

        self::assertSame(['notebook bag'], $this->phrases(self::BASE, 'note'));
    }

    #[Test]
    public function theSemanticStageWithoutAimLeavesTheTitleMatches(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);
        $titleMatches = $this->titles(self::BASE, 'note');

        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED + [FeatureSettings::AUTOCOMPLETE_SEMANTIC => true]);

        self::assertCount(5, $titleMatches);
        self::assertSame($titleMatches, $this->titles(self::BASE, 'note'));
        self::assertSame([], $this->titles(self::BASE, 'laptop'));
    }
}
