<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Autocomplete\AutocompleteMiddleware;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

final class AutocompleteTest extends FunctionalTestCase
{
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
                ['title' => 'Notebook bag', 'type' => 'page', 'url' => self::BASE . 'bag'],
                ['title' => 'Notebook fair', 'type' => 'page', 'url' => self::BASE . 'fair'],
                ['title' => 'Notebook guide', 'type' => 'page', 'url' => self::BASE . 'guide'],
                ['title' => 'Notebook stand', 'type' => 'page', 'url' => self::BASE . 'stand'],
                ['title' => 'Travel notebook', 'type' => 'page', 'url' => self::BASE . 'travel-notebook'],
            ],
            $this->suggest(self::BASE . 'search', 'note')
        );
        self::assertSame(['Notebook repair'], $this->titles(self::OTHER_BASE, 'note'));
    }

    #[Test]
    public function suggestsTitlesOfTheRequestedLanguage(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(
            [
                ['title' => 'Notebook-Messe', 'type' => 'page', 'url' => self::BASE . 'de/notebook-messe'],
                ['title' => 'Notebook guide', 'type' => 'page', 'url' => self::BASE . 'de/notebook-ratgeber'],
            ],
            $this->suggest(self::BASE . 'de/suche', 'note')
        );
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
        self::assertSame(['notebook bag', 'notebook fair', 'notebook guide'], $this->phrases(self::BASE, 'note', (new InternalRequestContext())->withFrontendUserId(1)));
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
    public function neverSuggestsAPhraseSearchedOnASingleDay(): void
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

    /**
     * @return list<array{title: string, type: string, url: string}>
     */
    private function suggest(string $url, string $term, ?InternalRequestContext $context = null): array
    {
        return $this->complete($url, $term, $context)['records'];
    }

    /**
     * @return list<string>
     */
    private function phrases(string $url, string $term, ?InternalRequestContext $context = null): array
    {
        return $this->complete($url, $term, $context)['phrases'];
    }

    /**
     * @return array<mixed>
     */
    private function complete(string $url, string $term, ?InternalRequestContext $context): array
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest($url))->withQueryParameter(AutocompleteMiddleware::PARAMETER, $term),
            $context
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['records', 'phrases'], array_keys($body));

        return $body;
    }

    /**
     * @return list<string>
     */
    private function titles(string $url, string $term, ?InternalRequestContext $context = null): array
    {
        return array_column($this->suggest($url, $term, $context), 'title');
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeSite(string $identifier, int $rootPageId, string $base, array $settings): void
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write($identifier, [
            'base' => $base,
            'rootPageId' => $rootPageId,
            'dependencies' => ['tpwd/ke_search', 'xima/kesearch-extended'],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $settingsTree = [];
        foreach ($settings as $path => $value) {
            $settingsTree = ArrayUtility::setValueByPath($settingsTree, $path, $value, '.');
        }
        $siteWriter->writeSettings($identifier, $settingsTree);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        file_put_contents(
            Environment::getConfigPath() . '/sites/' . $identifier . '/setup.typoscript',
            "page = PAGE\npage.10 = TEXT\npage.10.value = page content\n"
        );
    }
}
