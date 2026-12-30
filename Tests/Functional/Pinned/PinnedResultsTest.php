<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Pinned;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Service\SearchService;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResults;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultsQuery;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\JoinTableHook;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\WordParts\WordPartsTrait;

/**
 * The index row with uid 7 belongs to page 107, and so on. "notebook" finds
 * "Notebook fair" and "Shoulder bag" without any feature.
 */
final class PinnedResultsTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;
    use WordPartsTrait;

    private const INDEX = 'tx_kesearch_index';

    private const KITCHEN = 'pages_114';

    private const LIBRARY = 'pages_106';

    private const SHOULDER_BAG = 'pages_102';

    private const TYPE_FILTER = 1;

    protected array $testExtensionsToLoad = [
        'georgringer/news',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/combinations.csv');
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)
            ->executeStatement('UPDATE ' . self::INDEX . ' SET targetpid = uid + 100');
        $this->useSite([]);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST'], $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ke_search']['searchWordLength']);
        $context = $this->get(Context::class);
        $context->setAspect('frontend.user', new UserAspect());
        $context->setAspect('language', new LanguageAspect());
        $this->switchWordParts(false);
        $this->deleteSites();
        parent::tearDown();
    }

    #[Test]
    public function pinnedResultsComeFirstInTheirOrderAndOnlyOnce(): void
    {
        $this->pin('notebook', [self::KITCHEN, self::SHOULDER_BAG, self::LIBRARY]);

        $rows = $this->get(SearchService::class)->search($this->searchRequest('Notebook'))->getResults();

        self::assertSame(['Kitchen', 'Shoulder bag', 'Library', 'Notebook fair'], array_column($rows, 'title'));
    }

    #[Test]
    public function otherSearchesStayAsTheyAre(): void
    {
        $this->pin('notebook sale', [self::KITCHEN]);

        $scores = $this->searchScores('notebook');

        self::assertSame($this->withoutExtension(fn (): array => $this->searchScores('notebook')), $scores);
    }

    #[Test]
    public function nothingIsPinnedIfTheSettingIsOff(): void
    {
        $this->pin('notebook', [self::KITCHEN]);
        $this->useSite([FeatureSettings::PINNED_RESULTS => false]);

        self::assertNotContains('Kitchen', array_keys($this->searchResults('notebook')));
    }

    #[Test]
    public function synonymsApplyIfTheyAreOnAndComeAfterThePhraseAsTyped(): void
    {
        $this->pin('laptop', [self::KITCHEN]);
        $this->pin('notebook', [self::LIBRARY]);
        $this->useSite([FeatureSettings::SYNONYMS => true]);
        self::assertSame(['Library', 'Kitchen'], array_slice(array_keys($this->searchResults('notebook')), 0, 2));

        $this->useSite([FeatureSettings::SYNONYMS => false]);
        self::assertNotContains('Kitchen', array_keys($this->searchResults('notebook')));
    }

    /**
     * @return \Generator<string, array{bool, bool}>
     */
    public static function featureProvider(): \Generator
    {
        yield 'no other feature' => [false, false];
        yield 'no other feature, facet' => [false, true];
        yield 'all features' => [true, false];
        yield 'all features, facet' => [true, true];
    }

    #[Test]
    #[DataProvider('featureProvider')]
    public function pinnedResultsAreAddedToTheResultsAndFacetsOfTheOtherFeatures(bool $features, bool $facet): void
    {
        $this->switchWordParts($features);
        $this->fillWordParts($features);
        $this->useSite([
            FeatureSettings::SYNONYMS => $features,
            FeatureSettings::BOOST_KEYWORDS => $features,
            FeatureSettings::RANKING_FACTOR => $features,
        ]);
        $filter = $facet ? [self::TYPE_FILTER => 'product'] : [];
        $before = array_keys($this->searchResults('notebook', $filter));
        $tagsBefore = $this->tagCounts('notebook', $filter);
        $this->pin('notebook', [self::KITCHEN, self::SHOULDER_BAG, self::LIBRARY]);

        $titles = array_keys($this->searchResults('notebook', $filter));

        $pinned = $facet ? ['Kitchen', 'Shoulder bag'] : ['Kitchen', 'Shoulder bag', 'Library'];
        self::assertSame([...$pinned, ...array_values(array_diff($before, $pinned))], $titles);
        $tagsBefore['product']++;
        if (!$facet) {
            $tagsBefore['event']++;
        }
        self::assertSame($tagsBefore, $this->tagCounts('notebook', $filter));
    }

    #[Test]
    public function pagesAndTotalCountIncludePinnedResultsOnce(): void
    {
        $this->pin('notebook', [self::KITCHEN, self::SHOULDER_BAG]);

        $titles = [];
        foreach ([1, 2] as $page) {
            $result = $this->get(SearchService::class)->search($this->pagedRequest($page, 'sortdate asc'));
            self::assertSame(3, $result->getTotalCount());
            $titles[] = array_column($result->getResults(), 'title');
        }

        self::assertSame([['Kitchen', 'Shoulder bag'], ['Notebook fair']], $titles);
    }

    /**
     * @return array<string, array{array<string, int|string>}>
     */
    public static function invisibleIndexRowProvider(): array
    {
        return [
            'user group' => [['fe_group' => '1']],
            'start time' => [['starttime' => 2100000000]],
            'end time' => [['endtime' => 946684800]],
            'language' => [['language' => 1]],
            'other storage folder' => [['pid' => 30]],
        ];
    }

    /**
     * @param array<string, int|string> $columns
     */
    #[Test]
    #[DataProvider('invisibleIndexRowProvider')]
    public function recordsTheVisitorMayNotFindAreNotPinned(array $columns): void
    {
        $this->pin('notebook', [self::KITCHEN]);
        self::assertContains('Kitchen', array_keys($this->searchResults('notebook')));

        $this->getConnectionPool()->getConnectionForTable(self::INDEX)->update(self::INDEX, $columns, ['uid' => 14]);

        self::assertNotContains('Kitchen', array_keys($this->searchResults('notebook')));
        self::assertSame($this->withoutExtension(fn (): array => $this->tagCounts('notebook')), $this->tagCounts('notebook'));
    }

    #[Test]
    public function membersSeeThePinnedResultsOfTheirGroup(): void
    {
        $this->pin('notebook', [self::KITCHEN]);
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)->update(self::INDEX, ['fe_group' => '1'], ['uid' => 14]);
        $this->get(Context::class)->setAspect('frontend.user', new UserAspect(null, [0, -2, 1]));

        self::assertSame('Kitchen', array_key_first($this->searchResults('notebook')));
    }

    /**
     * @return array<string, array{array<string, int|string>}>
     */
    public static function inactivePinnedResultProvider(): array
    {
        return [
            'hidden' => [['hidden' => 1]],
            'deleted' => [['deleted' => 1]],
            'not started' => [['starttime' => 2100000000]],
            'ended' => [['endtime' => 946684800]],
            'other language' => [['sys_language_uid' => 1]],
            'other storage folder' => [['pid' => 30]],
        ];
    }

    /**
     * @param array<string, int|string> $columns
     */
    #[Test]
    #[DataProvider('inactivePinnedResultProvider')]
    public function inactivePinnedResultsDoNotApply(array $columns): void
    {
        $this->pin('notebook', [self::KITCHEN], $columns);

        self::assertNotContains('Kitchen', array_keys($this->searchResults('notebook')));
    }

    #[Test]
    public function translationsOfTheRecordsArePinned(): void
    {
        $index = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $index->insert(self::INDEX, ['pid' => 20, 'title' => 'Küche', 'content' => 'Töpfe', 'type' => 'page', 'targetpid' => '114', 'language' => 1]);
        $index->insert(self::INDEX, ['pid' => 20, 'title' => 'Absatz', 'content' => 'Text', 'type' => 'content', 'targetpid' => '103#c8', 'language' => 1]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', ['uid' => 7, 'pid' => 103]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->insert('tt_content', ['uid' => 8, 'pid' => 103, 'sys_language_uid' => 1, 'l18n_parent' => 7]);
        $this->pin('notebook', ['tt_content_7', self::KITCHEN], ['sys_language_uid' => -1]);
        $this->get(Context::class)->setAspect('language', new LanguageAspect(1));

        self::assertSame(['Absatz', 'Küche'], array_keys($this->searchResults('notebook')));
    }

    #[Test]
    public function contentElementsArePinnedWithoutTheirPage(): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)
            ->insert(self::INDEX, ['pid' => 20, 'title' => 'Paragraph', 'content' => 'Text', 'type' => 'content', 'targetpid' => '114#c7']);
        $this->pin('notebook', ['tt_content_7']);

        self::assertSame(['Paragraph', 'Notebook fair', 'Shoulder bag'], $this->sortedAfterFirst(array_keys($this->searchResults('notebook'))));
    }

    #[Test]
    public function newsAndTheirTranslationsArePinned(): void
    {
        $news = $this->getConnectionPool()->getConnectionForTable('tx_news_domain_model_news');
        $news->insert('tx_news_domain_model_news', ['uid' => 7, 'pid' => 1, 'title' => 'Fair']);
        $news->insert('tx_news_domain_model_news', ['uid' => 8, 'pid' => 1, 'title' => 'Messe', 'sys_language_uid' => 1, 'l10n_parent' => 7]);
        $index = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $index->insert(self::INDEX, ['pid' => 20, 'title' => 'Fair', 'content' => 'Text', 'type' => 'news', 'targetpid' => '1', 'orig_uid' => 7]);
        $index->insert(self::INDEX, ['pid' => 20, 'title' => 'Messe', 'content' => 'Text', 'type' => 'news', 'targetpid' => '1', 'orig_uid' => 8, 'language' => 1]);
        $this->pin('notebook', ['tx_news_domain_model_news_7'], ['sys_language_uid' => -1]);

        self::assertSame('Fair', array_key_first($this->searchResults('notebook')));
        $this->get(Context::class)->setAspect('language', new LanguageAspect(1));
        self::assertSame(['Messe'], array_keys($this->searchResults('notebook')));
    }

    #[Test]
    public function shortPhraseFindsOnlyItsPinnedResults(): void
    {
        $this->pin('hr', [self::KITCHEN]);

        self::assertSame(['Kitchen'], array_keys($this->searchResults('HR')));
        self::assertSame($this->withoutExtension(fn (): array => array_keys($this->searchResults('it'))), array_keys($this->searchResults('it')));
    }

    #[Test]
    public function shortPhraseDoesNotAddItsKeywordResults(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ke_search']['searchWordLength'] = 9;
        $this->pin('notebook', [self::KITCHEN]);

        self::assertSame(['Kitchen'], array_keys($this->searchResults('notebook')));
        self::assertSame(1, array_sum(array_intersect_key($this->tagCounts('notebook'), ['product' => 0, 'event' => 0])));
        self::assertSame([], $this->searchResults('notebook', [self::TYPE_FILTER => 'event']));
    }

    #[Test]
    public function shortPhraseKeepsTheResultsOfItsSynonyms(): void
    {
        $this->useSite([FeatureSettings::SYNONYMS => true]);
        $this->getConnectionPool()->getConnectionForTable(SynonymRepository::TABLE)
            ->insert(SynonymRepository::TABLE, ['pid' => 20, 'terms' => "hr\nlibrary", 'mode' => 'equivalent']);
        $this->pin('hr', [self::KITCHEN]);

        self::assertSame(['Kitchen', 'Library'], array_slice(array_keys($this->searchResults('hr')), 0, 2));
    }

    #[Test]
    public function recordIndexedInSeveralFoldersIsPinnedOnce(): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)
            ->insert(self::INDEX, ['pid' => 30, 'title' => 'Kitchen', 'content' => 'Text', 'type' => 'page', 'targetpid' => '114']);
        $this->pin('notebook', [self::KITCHEN]);

        self::assertCount(1, $this->get(PinnedResults::class)->find('notebook', [20, 30], 0));
    }

    /**
     * @return \Generator<string, array{list<string>}>
     */
    public static function severalIndexRowsProvider(): \Generator
    {
        yield 'the search finds every pinned record' => [[self::SHOULDER_BAG]];
        yield 'the search does not find every pinned record' => [[self::SHOULDER_BAG, self::KITCHEN]];
    }

    /**
     * @param list<string> $records
     */
    #[Test]
    #[DataProvider('severalIndexRowsProvider')]
    public function recordIndexedInSeveralFoldersIsListedAndCountedOnce(array $records): void
    {
        $this->pin('notebook', $records);
        $titles = array_keys($this->searchResults('notebook'));
        $tagCounts = $this->tagCounts('notebook');
        $index = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $index->insert(self::INDEX, ['pid' => 30, 'title' => 'Shoulder bag', 'content' => 'Fits a notebook', 'type' => 'page', 'tags' => '#product#', 'targetpid' => '102']);
        $index->insert(self::INDEX, ['pid' => 30, 'title' => 'Kitchen', 'content' => 'Text', 'type' => 'page', 'tags' => '#product#', 'targetpid' => '114']);

        $result = $this->get(SearchService::class)->search($this->searchRequest('notebook', [], '20,30'));

        self::assertSame($titles, array_column($result->getResults(), 'title'));
        self::assertSame(count($titles), $result->getTotalCount());
        self::assertSame($tagCounts, $this->tagCounts('notebook', [], '20,30'));
    }

    #[Test]
    public function recordWithSeveralIndexRowsStaysAsItIsWithoutAPin(): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)
            ->insert(self::INDEX, ['pid' => 30, 'title' => 'Shoulder bag', 'content' => 'Fits a notebook', 'type' => 'page', 'tags' => '#product#', 'targetpid' => '102']);
        $this->pin('notebook sale', [self::SHOULDER_BAG]);

        $titles = array_column($this->get(SearchService::class)->search($this->searchRequest('notebook', [], '20,30'))->getResults(), 'title');

        self::assertCount(2, array_keys($titles, 'Shoulder bag', true));
    }

    #[Test]
    public function pinnedResultsComeFirstWithoutAnySorting(): void
    {
        $this->pin('notebook', [self::KITCHEN, self::SHOULDER_BAG]);

        $titles = [];
        foreach ([1, 2] as $page) {
            $result = $this->get(SearchService::class)->search($this->pagedRequest($page, ''));
            self::assertSame(3, $result->getTotalCount());
            $titles[] = array_column($result->getResults(), 'title');
        }

        self::assertSame([['Kitchen', 'Shoulder bag'], ['Notebook fair']], $titles);
    }

    #[Test]
    public function searchUidsReturnsPinnedResultsFirstWithoutAnySorting(): void
    {
        $this->pin('notebook', [self::KITCHEN, self::SHOULDER_BAG]);

        self::assertSame([14, 2, 1], $this->get(SearchService::class)->searchUids($this->pagedRequest(1, '')));
    }

    /**
     * @return \Generator<string, array{string, list<int>}>
     */
    public static function indexColumnSortingProvider(): \Generator
    {
        yield 'ascending' => ['sortdate asc', [14, 2, 15, 5, 1]];
        yield 'descending' => ['sortdate desc', [14, 2, 1, 5, 15]];
        yield 'without direction' => ['title', [14, 2, 5, 1, 15]];
        yield 'several columns' => ['type desc, sortdate asc', [14, 2, 15, 5, 1]];
    }

    /**
     * @param list<int> $uids
     */
    #[Test]
    #[DataProvider('indexColumnSortingProvider')]
    public function pinnedResultsComeFirstInEverySortingByAColumnOfTheIndex(string $sorting, array $uids): void
    {
        $index = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $index->update(self::INDEX, ['content' => 'Fits a notebook', 'sortdate' => 1700000000], ['uid' => 15]);
        $index->update(self::INDEX, ['content' => 'Charges a notebook', 'sortdate' => 1770000000], ['uid' => 5]);
        $this->pin('notebook', [self::KITCHEN, self::SHOULDER_BAG]);
        $searchService = $this->get(SearchService::class);

        $rows = [];
        foreach ([1, 2, 3] as $page) {
            array_push($rows, ...$searchService->search($this->pagedRequest($page, $sorting))->getResults());
        }

        self::assertSame($uids, array_map(intval(...), array_column($rows, 'uid')));
        self::assertSame($uids, $searchService->searchUids($this->pagedRequest(1, $sorting)));
    }

    /**
     * @return \Generator<string, array{bool}>
     */
    public static function hookOrderProvider(): \Generator
    {
        yield 'before this extension' => [true];
        yield 'after this extension' => [false];
    }

    #[Test]
    #[DataProvider('hookOrderProvider')]
    public function pinnedResultsComeFirstIfAnotherExtensionJoinsATable(bool $before): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_users')->insert('be_users', ['uid' => 1, 'username' => 'editor']);
        if ($before) {
            $this->registerHookBeforeExtension(JoinTableHook::class);
        } else {
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['getQueryParts'][] = JoinTableHook::class;
        }
        $this->pin('notebook', [self::KITCHEN, self::SHOULDER_BAG]);

        $rows = $this->get(SearchService::class)->search($this->searchRequest('notebook'))->getResults();

        self::assertSame(['Kitchen', 'Shoulder bag', 'Notebook fair'], array_column($rows, 'title'));
        self::assertSame([14, 2, 1], $this->getSearchResultUids());
    }

    /**
     * Another extension can name its method like the one of ke_search.
     *
     * @return list<int>
     */
    private function getSearchResultUids(): array
    {
        $rows = $this->get(SearchService::class)->search($this->searchRequest('notebook'))->getResults();

        return array_map(intval(...), array_column($rows, 'uid'));
    }

    #[Test]
    public function finalQueryKeepsTheAccessConditions(): void
    {
        $this->pin('notebook', [self::KITCHEN]);
        $searchService = $this->get(SearchService::class);
        [$context, $db] = $this->callPrivate($searchService, 'buildContextAndDb', $this->searchRequest('notebook'));
        $this->callPrivate($searchService, 'buildSearchPhrase', $context);
        $where = $db->getQueryParts()['WHERE'];
        $index = $this->getConnectionPool()->getConnectionForTable(self::INDEX);
        $query = 'SELECT uid FROM ' . self::INDEX . ' WHERE ' . $where;
        self::assertContains(14, array_map(intval(...), $index->executeQuery($query)->fetchFirstColumn()));

        $index->update(self::INDEX, ['fe_group' => '1'], ['uid' => 14]);

        self::assertNotContains(14, array_map(intval(...), $index->executeQuery($query)->fetchFirstColumn()));
    }

    #[Test]
    public function settingsOfTheSiteOfTheSearchApply(): void
    {
        $this->pin('notebook', [self::KITCHEN]);
        $this->pin('hr', [self::KITCHEN]);
        $site = $this->createSite('pinned-off', 1, [FeatureSettings::PINNED_RESULTS => false]);
        $request = (new ServerRequest('https://example.com/'))->withAttribute('site', $site);

        foreach (['notebook', 'hr'] as $searchWord) {
            $searchRequest = SearchRequest::fromArray([
                'searchWord' => $searchWord,
                'startingPoints' => '20',
                'request' => $request,
                'conf' => ['resultsPerPage' => 50, 'filters' => '', 'hiddenfilters' => '', 'sortByAdmin' => 'score desc', 'sortWithoutSearchword' => 'sortdate desc'],
            ]);
            self::assertArrayNotHasKey(PinnedResultsQuery::COLUMN, $this->get(SearchService::class)->search($searchRequest)->getResults()[0]);
        }
    }

    /**
     * @param list<string> $titles
     * @return list<string>
     */
    private function sortedAfterFirst(array $titles): array
    {
        $others = array_slice($titles, 1);
        sort($others);

        return [$titles[0], ...$others];
    }

    private function pagedRequest(int $page, string $sorting): SearchRequest
    {
        return new SearchRequest(
            searchWord: 'notebook',
            startingPoints: '20',
            page: $page,
            limit: 2,
            conf: [
                'resultsPerPage' => 2,
                'filters' => '',
                'hiddenfilters' => '',
                'sortByAdmin' => $sorting,
                'sortWithoutSearchword' => 'sortdate desc',
            ],
        );
    }

    /**
     * @param list<string> $records
     * @param array<string, int|string> $columns
     */
    private function pin(string $phrases, array $records, array $columns = []): void
    {
        $this->getConnectionPool()->getConnectionForTable(PinnedResultRepository::TABLE)->insert(
            PinnedResultRepository::TABLE,
            $columns + ['pid' => 20, 'phrases' => $phrases, 'records' => implode(',', $records)],
        );
    }

    /**
     * @param array<string, bool> $settings
     */
    private function useSite(array $settings): void
    {
        $settings += [FeatureSettings::SYNONYMS => false, FeatureSettings::RANKING_FACTOR => false];
        $this->setRequestSite($this->createSite('pinned-' . substr(md5(serialize($settings)), 0, 8), 1, $settings));
    }
}
