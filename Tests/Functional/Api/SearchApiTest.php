<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Api;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Api\SearchApiMiddleware;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;

/**
 * Requests the search endpoint on the pages of the ke_search plugins in
 * Tests/Functional/Fixtures/search-api.csv and compares it with the plugin.
 */
final class SearchApiTest extends FunctionalTestCase
{
    private const BASE = 'https://search-api.example.com/';

    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/search-api.csv');
        $this->writeSite(true);
    }

    #[Test]
    public function resultsMatchThePlugin(): void
    {
        $searches = [
            ['search', ['sword' => 'notebook']],
            ['search', ['sword' => 'notebook', 'page' => '2']],
            ['search', ['sword' => 'repair']],
            ['search', ['sword' => '']],
            ['search', ['sword' => '', 'page' => '3']],
            ['search', ['sword' => 'notebook', 'filter' => [1 => 'product']]],
            ['de/suche', ['sword' => 'notebook']],
            ['products', ['sword' => 'notebook']],
            ['products', ['sword' => '']],
            ['sorted', ['sword' => 'notebook']],
            ['sorted', ['sword' => '']],
        ];
        foreach ($searches as [$path, $parameters]) {
            $pluginParameters = ['sword' => $parameters['sword']];
            if (isset($parameters['page'])) {
                $pluginParameters['page'] = $parameters['page'];
            }
            foreach ($parameters['filter'] ?? [] as $filterUid => $tag) {
                $pluginParameters['filter_' . $filterUid] = $tag;
            }
            $message = $path . ' ' . json_encode($parameters);
            $plugin = $this->plugin($path, $pluginParameters);
            $response = $this->search($path, $parameters);

            self::assertNotSame([], $plugin['titles'], $message);
            self::assertSame($plugin['titles'], array_column($response['results'], 'title'), $message);
            self::assertSame($plugin['options'], array_map(
                static fn (array $option): array => [$option['tag'], $option['title'], $option['selected'] ? null : $option['results']],
                $response['facets'][0]['options'] ?? [],
            ), $message);
        }
    }

    #[Test]
    public function pinnedResultsComeFirstOnceAndAreCounted(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', ['targetpid' => 5], ['uid' => 8]);
        $this->getConnectionPool()->getConnectionForTable(PinnedResultRepository::TABLE)
            ->insert(PinnedResultRepository::TABLE, ['pid' => 20, 'phrases' => 'notebook', 'records' => 'pages_5']);

        $response = $this->search('search', ['sword' => 'notebook']);

        self::assertSame('Delivery', $response['results'][0]['title']);
        self::assertTrue($response['results'][0]['pinned']);
        self::assertFalse($response['results'][1]['pinned']);
        self::assertSame(6, $response['total']);
        self::assertSame(['event' => 2, 'product' => 4], array_column($response['facets'][0]['options'], 'results', 'tag'));
        $titles = $this->titlesOfAllPages('search', 'notebook');
        self::assertCount(6, $titles);
        self::assertSame(array_unique($titles), $titles);
        self::assertSame($titles[0], $this->plugin('search', ['sword' => 'notebook'])['titles'][0]);
        self::assertSame('Delivery', $this->search('search', ['sword' => 'notebook', 'filter' => [1 => 'product']])['results'][0]['title']);
        self::assertNotContains('Delivery', array_column($this->search('search', ['sword' => 'notebook', 'filter' => [1 => 'event']])['results'], 'title'));
    }

    #[Test]
    public function pluginMarksPinnedResultsInTheLanguageOfThePage(): void
    {
        foreach ([8 => 0, 17 => 1] as $indexUid => $language) {
            $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')
                ->update('tx_kesearch_index', ['targetpid' => 5], ['uid' => $indexUid]);
            $this->getConnectionPool()->getConnectionForTable(PinnedResultRepository::TABLE)
                ->insert(PinnedResultRepository::TABLE, ['pid' => 20, 'phrases' => 'notebook', 'records' => 'pages_5', 'sys_language_uid' => $language]);
        }

        foreach (['search' => 'Recommended', 'de/suche' => 'Empfohlen'] as $path => $label) {
            $request = (new InternalRequest(self::BASE . $path))->withQueryParameter('tx_kesearch_pi1[sword]', 'notebook');
            $body = (string)$this->executeFrontendSubRequest($request)->getBody();

            self::assertSame(1, substr_count($body, '<span class="tx-ximatypo3kesearchextended-pinned">' . $label . '</span>'), $path);
        }
    }

    #[Test]
    public function facetsCountTheResults(): void
    {
        self::assertSame([[
            'uid' => 1,
            'title' => 'Type',
            'options' => [
                ['tag' => 'event', 'title' => 'Event', 'results' => 2, 'selected' => false],
                ['tag' => 'product', 'title' => 'Product', 'results' => 3, 'selected' => false],
            ],
        ]], $this->search('search', ['sword' => 'notebook'])['facets']);
    }

    #[Test]
    public function selectedOptionIsTheOnlyOptionOfItsFacet(): void
    {
        $response = $this->search('search', ['sword' => 'notebook', 'filter' => [1 => ['product']]]);

        self::assertSame(3, $response['total']);
        self::assertSame([['tag' => 'product', 'title' => 'Product', 'results' => 3, 'selected' => true]], $response['facets'][0]['options']);
    }

    #[Test]
    public function tagsOfOneFilterFindRecordsWithAnyOfThem(): void
    {
        $response = $this->search('search', ['sword' => 'notebook', 'filter' => [1 => ['product', 'event']]]);

        self::assertSame(5, $response['total']);
        self::assertSame([true, true], array_column($response['facets'][0]['options'], 'selected'));
    }

    #[Test]
    public function preselectedOptionOfThePluginApplies(): void
    {
        $response = $this->search('products', ['sword' => 'notebook']);

        self::assertSame(['Office notebook', 'Shoulder bag', 'Docking station'], array_column($response['results'], 'title'));
        self::assertTrue($response['facets'][0]['options'][0]['selected']);
    }

    #[Test]
    public function onlyOptionsOfTheFiltersOfThePluginCanBeSelected(): void
    {
        $unfiltered = $this->search('search', ['sword' => 'notebook']);

        self::assertSame($unfiltered, $this->search('search', ['sword' => 'notebook', 'filter' => [1 => 'unknown']]));
        self::assertSame($unfiltered, $this->search('search', ['sword' => 'notebook', 'filter' => [2 => 'event']]));
        self::assertSame($unfiltered, $this->search('search', ['sword' => 'notebook', 'filter' => [1 => [['product']]]]));
    }

    #[Test]
    public function responseHasOnlyTheDocumentedFields(): void
    {
        $response = $this->search('search', ['sword' => 'office']);

        self::assertSame(['searchWord', 'total', 'page', 'pages', 'results', 'facets'], array_keys($response));
        self::assertSame([
            'title' => 'Office notebook',
            'url' => self::BASE . 'about',
            'type' => 'page',
            'teaser' => 'Office equipment for every desk',
            'date' => date(\DateTimeInterface::ATOM, 1776254400),
            'pinned' => false,
        ], $response['results'][0]);
    }

    #[Test]
    public function pagesFollowTheResultsPerPageOfThePlugin(): void
    {
        $firstPage = $this->search('search', ['sword' => 'notebook']);
        $secondPage = $this->search('search', ['sword' => 'notebook', 'page' => '2']);

        self::assertSame([5, 1, 2], [$firstPage['total'], $firstPage['page'], $firstPage['pages']]);
        self::assertCount(3, $firstPage['results']);
        self::assertSame([5, 2, 2], [$secondPage['total'], $secondPage['page'], $secondPage['pages']]);
        self::assertCount(2, $secondPage['results']);
    }

    #[Test]
    public function unusablePageNumberIsTheFirstPage(): void
    {
        $firstPage = $this->search('search', ['sword' => 'notebook']);

        foreach (['1e30', '1000000000000000000000', (string)PHP_INT_MAX, '0', '-2', 'two', ['2']] as $page) {
            self::assertSame($firstPage, $this->search('search', ['sword' => 'notebook', 'page' => $page]), (string)json_encode($page));
        }
        self::assertSame([], $this->search('search', ['sword' => 'notebook', 'page' => '1000000'])['results']);
    }

    #[Test]
    public function searchWordWithInvalidEncodingIsRefused(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE . 'search'))->withQueryParameter(SearchApiMiddleware::PARAMETER . '[sword]', "note\xffbook")
        );

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['error' => 'The search word is not valid UTF-8.'], json_decode((string)$response->getBody(), true));
    }

    #[Test]
    public function accessRulesAndStartingPointsApply(): void
    {
        $anonymousTitles = $this->titlesOfAllPages('search', 'notebook');
        $memberTitles = $this->titlesOfAllPages('search', 'notebook', (new InternalRequestContext())->withFrontendUserId(1));

        self::assertNotContains('Notebook members', $anonymousTitles);
        self::assertContains('Notebook members', $memberTitles);
        foreach (['Notebook preview', 'Notebook-Messe', 'Notebook archive'] as $title) {
            self::assertNotContains($title, $anonymousTitles);
            self::assertNotContains($title, $memberTitles);
        }
        self::assertSame(['Notebook-Messe'], $this->titlesOfAllPages('de/suche', 'notebook'));
    }

    #[Test]
    public function protectedPageAnswersOnlyMembers(): void
    {
        $request = (new InternalRequest(self::BASE . 'member-search'))->withQueryParameter(SearchApiMiddleware::PARAMETER . '[sword]', 'notebook');

        self::assertNotSame(200, $this->executeFrontendSubRequest($request)->getStatusCode());
        self::assertContains('Notebook members', array_column($this->search('member-search', ['sword' => 'notebook'], (new InternalRequestContext())->withFrontendUserId(1))['results'], 'title'));
    }

    #[Test]
    public function pageWithoutSearchAnswersNotFound(): void
    {
        foreach (['about', 'without-storage'] as $path) {
            $response = $this->executeFrontendSubRequest(
                (new InternalRequest(self::BASE . $path))->withQueryParameter(SearchApiMiddleware::PARAMETER . '[sword]', 'notebook')
            );

            self::assertSame(404, $response->getStatusCode(), $path);
            self::assertSame(['error' => 'This page has no search.'], json_decode((string)$response->getBody(), true), $path);
        }
    }

    #[Test]
    public function disabledSettingRendersThePage(): void
    {
        $this->writeSite(false);

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE . 'search'))->withQueryParameter(SearchApiMiddleware::PARAMETER . '[sword]', 'notebook')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('result-title', (string)$response->getBody());
    }

    #[Test]
    public function postRequestRendersThePage(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE . 'search'))->withMethod('POST')->withQueryParameter(SearchApiMiddleware::PARAMETER . '[sword]', 'notebook')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('result-title', (string)$response->getBody());
    }

    /**
     * @return list<string>
     */
    private function titlesOfAllPages(string $path, string $searchWord, ?InternalRequestContext $context = null): array
    {
        $titles = [];
        $page = 1;
        do {
            $response = $this->search($path, ['sword' => $searchWord, 'page' => (string)$page], $context);
            $titles = [...$titles, ...array_column($response['results'], 'title')];
        } while ($page++ < $response['pages']);

        return $titles;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    private function search(string $path, array $parameters, ?InternalRequestContext $context = null): array
    {
        $request = new InternalRequest(self::BASE . $path);
        foreach ($this->flatten([SearchApiMiddleware::PARAMETER => $parameters]) as $name => $value) {
            $request = $request->withQueryParameter($name, $value);
        }
        $response = $this->executeFrontendSubRequest($request, $context);

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    /**
     * @param array<string, string> $parameters
     * @return array{titles: list<string>, options: list<array{string, string, ?int}>} the result titles and the
     *     tag, title and count of the options of the first filter, without a count once an option is selected
     */
    private function plugin(string $path, array $parameters): array
    {
        $request = new InternalRequest(self::BASE . $path);
        foreach ($parameters as $name => $value) {
            $request = $request->withQueryParameter('tx_kesearch_pi1[' . $name . ']', $value);
        }
        $response = $this->executeFrontendSubRequest($request);
        self::assertSame(200, $response->getStatusCode());
        $body = (string)$response->getBody();
        preg_match_all('#<span class="result-title">(.*?)</a>#s', $body, $titles);
        preg_match_all('#<option value="([^"]+)"[^>]*>\s*(.*?)(?: \((\d+)\))?\s*</option>#s', $body, $options, PREG_SET_ORDER);

        return [
            'titles' => array_map(static fn (string $title): string => trim(html_entity_decode(strip_tags($title))), $titles[1]),
            'options' => array_map(static fn (array $option): array => [$option[1], $option[2], isset($option[3]) ? (int)$option[3] : null], $options),
        ];
    }

    /**
     * @param array<mixed> $parameters
     * @return array<string, string>
     */
    private function flatten(array $parameters, string $prefix = ''): array
    {
        $flat = [];
        foreach ($parameters as $name => $value) {
            $key = $prefix === '' ? (string)$name : $prefix . '[' . $name . ']';
            $flat = is_array($value) ? [...$flat, ...$this->flatten($value, $key)] : [...$flat, $key => (string)$value];
        }

        return $flat;
    }

    private function writeSite(bool $enabled): void
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('search-api', [
            'base' => self::BASE,
            'rootPageId' => 1,
            'dependencies' => ['typo3/fluid-styled-content', 'tpwd/ke_search', 'xima/kesearch-extended'],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $siteWriter->writeSettings('search-api', ['kesearchExtended' => ['searchApi' => ['enabled' => $enabled]]]);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        file_put_contents(
            Environment::getConfigPath() . '/sites/search-api/setup.typoscript',
            "page = PAGE\npage.10 < styles.content.get\n"
        );
    }
}
