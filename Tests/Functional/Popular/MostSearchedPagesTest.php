<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Popular;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Popular\MostSearchedPagesProcessor;

/**
 * Every phrase of the tests finds one page of
 * Tests/Functional/Fixtures/most-searched.csv, statistics are written relative
 * to the current time.
 */
final class MostSearchedPagesTest extends FunctionalTestCase
{
    use MostSearchedSiteTrait;

    private const BASE = 'https://most-searched.example.com/';
    private const OTHER_BASE = 'https://other.example.com/';

    private const SETTINGS = [
        FeatureSettings::MOST_SEARCHED_STARTING_POINTS => '20',
        FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => 2,
    ];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected array $configurationToUseInTestInstance = [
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
        $cacheManager = $this->get(CacheManager::class);
        $cacheManager->getCache('pages')->flush();
        $cacheManager->getCache('xima_typo3_kesearch_extended_most_searched')->flush();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/most-searched.csv');
        $this->writeSite('other', 50, self::OTHER_BASE, [FeatureSettings::MOST_SEARCHED_STARTING_POINTS => '60']);
    }

    #[Test]
    public function ranksPagesByTheDaysOfSuccessfulSearchesInThePeriod(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS + [FeatureSettings::MOST_SEARCHED_DAYS => 30]);
        $this->search('castle museum', [1, 2, 3]);
        $this->search('harbour tour', [1, 2, 3, 4]);
        $this->search('cathedral', [1, 2], searchesPerDay: 20);
        $this->search('lighthouse walk', [1, 2, 3, 4, 5], hits: 0);
        $this->search('market hall', [40, 41, 42, 43, 44]);
        $this->search('zoo tickets', [3]);

        self::assertSame(['Harbour tour', 'Castle museum', 'Concerts'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function addsTheDaysOfAllPhrasesLeadingToAPage(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('castle museum', [1, 2, 3, 4]);
        $this->search('harbour tour', [1, 2, 3]);
        $this->search('harbour', [5, 6]);

        self::assertSame(['Harbour tour', 'Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function ranksPagesOfTheSameDaysByTheirSearches(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('castle museum', [1, 2, 3, 4]);
        $this->search('harbour tour', [1, 2], searchesPerDay: 5);
        $this->search('harbour', [3, 4], searchesPerDay: 5);

        self::assertSame(['Harbour tour', 'Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function linksThePagesWithTheirUrl(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('harbour tour', [1, 2]);

        $html = $this->render(self::BASE . 'search');

        self::assertStringContainsString('<nav class="kesearch-extended-most-searched" aria-labelledby="c1-most-searched">', $html);
        self::assertStringContainsString('<h2 id="c1-most-searched">Popular pages</h2>', $html);
        self::assertStringContainsString('<li><a href="/harbour">Harbour tour</a></li>', $html);
    }

    #[Test]
    public function namesTheListWithoutAHeader(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('harbour tour', [1, 2]);
        $this->updateElement(['header' => '']);

        self::assertStringContainsString('<nav class="kesearch-extended-most-searched" aria-label="Most searched pages">', $this->render(self::BASE . 'search'));
    }

    #[Test]
    public function countsOnlySearchesOfTheRequestedLanguage(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('hafenrundfahrt', [1, 2], language: 1);
        $this->search('castle museum', [1, 2], language: 1);
        $this->search('cathedral', [1, 2]);

        self::assertSame(['Hafenrundfahrt'], $this->links(self::BASE . 'de/suche'));
        self::assertSame(['Concerts'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function countsOnlyTheStartingPointsInsideTheSite(): void
    {
        $this->writeSite('main', 1, self::BASE, [FeatureSettings::MOST_SEARCHED_STARTING_POINTS => '20,60'] + self::SETTINGS);
        $this->search('castle museum', [1, 2, 3], startingPoint: 60);
        $this->search('harbour tour', [1, 2]);

        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function showsProtectedPagesOnlyToMembersOfTheirGroup(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('member lounge', [1, 2, 3, 4]);
        $this->search('club', [1, 2, 3]);
        $this->search('castle museum', [1, 2]);

        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
        self::assertSame(
            ['Member lounge', 'Club calendar', 'Castle museum'],
            $this->links(self::BASE . 'search', (new InternalRequestContext())->withFrontendUserId(1)),
        );
    }

    #[Test]
    public function countsAPhraseForTheBestPageTheVisitorMaySee(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('calendar', [1, 2]);

        self::assertSame(['Event calendar'], $this->links(self::BASE . 'search'));
        self::assertSame(['Club calendar'], $this->links(self::BASE . 'search', (new InternalRequestContext())->withFrontendUserId(1)));
    }

    #[Test]
    public function ranksAgainWhenAParentIsRestrictedLater(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('walk', [1, 2]);
        self::assertSame(['Night tour'], $this->links(self::BASE . 'search'));

        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['fe_group' => '1', 'extendToSubpages' => 1], ['uid' => 16]);
        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_16']);

        self::assertSame(['Lighthouse walk'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function findsThePageBehindBetterRecordsOfOtherTypes(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        for ($record = 1; $record <= 30; $record++) {
            $connection->insert('tx_kesearch_index', [
                'pid' => 20,
                'title' => $record <= 10 ? 'Lighthouse news' : 'Filler ' . $record,
                'content' => $record <= 10 ? 'lighthouse lighthouse lighthouse lighthouse' : 'unrelated text',
                'type' => 'news',
                'targetpid' => '8',
            ]);
        }
        $this->search('lighthouse', [1, 2]);

        self::assertSame(['Lighthouse walk'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function expiresWithTheFirstListedPageThatEnds(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('walk', [1, 2]);
        $this->updateElement(['tx_ximatypo3kesearchextended_pages' => '4']);
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->update('pages', ['endtime' => time() + 600, 'extendToSubpages' => 1], ['uid' => 16]);
        $pages->update('pages', ['endtime' => time() + 300], ['uid' => 4]);

        self::assertSame(['Castle museum', 'Night tour'], $this->links(self::BASE . 'search'));
        $pageExpires = (int)$this->getConnectionPool()->getConnectionForTable('cache_pages')
            ->select(['expires'], 'cache_pages')->fetchOne();
        $rankingExpires = (int)$this->getConnectionPool()->getConnectionForTable('cache_xima_typo3_kesearch_extended_most_searched')
            ->select(['expires'], 'cache_xima_typo3_kesearch_extended_most_searched')->fetchOne();
        self::assertLessThanOrEqual(time() + 300, $pageExpires);
        self::assertLessThanOrEqual(time() + 600, $rankingExpires);
        self::assertGreaterThan(time() + 300, $rankingExpires);
    }

    #[Test]
    public function listsEditorialLinksFirstAndEachPageOnceUpToTheLimit(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('harbour tour', [1, 2, 3, 4]);
        $this->search('castle museum', [1, 2, 3]);
        $this->search('cathedral', [1, 2]);
        $this->updateElement(['tx_ximatypo3kesearchextended_pages' => '13,15,5,20,52,3', 'tx_ximatypo3kesearchextended_limit' => 3]);

        self::assertSame(['Concerts', 'Harbour tour', 'Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function showsEditorialLinksOnceTheirParentIsNoLongerRestricted(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('harbour tour', [1, 2]);
        $this->updateElement(['tx_ximatypo3kesearchextended_pages' => '15']);
        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));

        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['fe_group' => '', 'extendToSubpages' => 0], ['uid' => 14]);
        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_14']);

        self::assertSame(['Club calendar', 'Harbour tour'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function ranksPagesOnceTheirParentIsNoLongerRestricted(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('harbour tour', [1, 2, 3]);
        $this->search('club', [1, 2]);
        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));

        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['fe_group' => '', 'extendToSubpages' => 0], ['uid' => 14]);
        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_14']);

        self::assertSame(['Harbour tour', 'Club calendar'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function updatesTheListWhenAParentOfAnUnlistedPageIsRestricted(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('harbour tour', [1, 2, 3]);
        $this->search('walk', [1, 2]);
        $this->search('lighthouse', [4, 5]);
        $this->updateElement(['tx_ximatypo3kesearchextended_limit' => 1]);
        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));

        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['fe_group' => '1', 'extendToSubpages' => 1], ['uid' => 16]);
        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_16']);

        self::assertSame(['Lighthouse walk'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function showsEditorialLinksWithoutStartingPoints(): void
    {
        $this->writeSite('main', 1, self::BASE, [FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => 2]);
        $this->search('harbour tour', [1, 2, 3, 4]);
        $this->updateElement(['tx_ximatypo3kesearchextended_pages' => '4']);

        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function rendersNothingWithoutPages(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->search('zoo tickets', [1]);

        self::assertStringNotContainsString('<nav', $this->render(self::BASE . 'search'));
    }

    #[Test]
    public function cachesTheListWithTheTagsOfItsPagesAndTheLifetimeOfTheSetting(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS + [FeatureSettings::MOST_SEARCHED_CACHE_LIFETIME => 600]);
        $this->search('harbour tour', [1, 2]);
        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));

        $this->search('castle museum', [1, 2, 3]);
        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'), 'page cache');

        $this->get(CacheManager::class)->getCache('pages')->flush();
        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'), 'ranking cache');

        $tags = $this->getConnectionPool()->getConnectionForTable('cache_pages_tags')
            ->select(['tag'], 'cache_pages_tags')->fetchFirstColumn();
        self::assertContains('pageId_3', $tags);
        $expires = (int)$this->getConnectionPool()->getConnectionForTable('cache_pages')
            ->select(['expires'], 'cache_pages')->fetchOne();
        self::assertLessThanOrEqual(time() + 600, $expires);

        $this->get(CacheManager::class)->flushCachesInGroupByTag('pages', 'pageId_3');
        self::assertSame(['Castle museum', 'Harbour tour'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function usesAnOverriddenTemplate(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS, 'tt_content.' . MostSearchedPagesProcessor::CONTENT_TYPE . '.templateRootPaths.10 = EXT:xima_typo3_kesearch_extended/Tests/Functional/Fixtures/Templates/');
        $this->search('harbour tour', [1, 2]);

        self::assertStringContainsString('<p>Overridden: Harbour tour</p>', $this->render(self::BASE . 'search'));
    }

    /**
     * @param array<string, int|string> $values
     */
    private function updateElement(array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', $values, ['uid' => 1]);
    }

}
