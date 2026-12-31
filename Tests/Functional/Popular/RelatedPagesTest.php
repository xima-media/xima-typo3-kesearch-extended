<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Popular;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Popular\RelatedPagesProcessor;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion\RestrictedContentTrait;

/**
 * The element is on page 2 of Tests/Functional/Fixtures/most-searched.csv. The
 * vector of its index row points along the first axis, those of the other rows
 * turn away from it by the given degrees.
 */
final class RelatedPagesTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;
    use MostSearchedSiteTrait;
    use RestrictedContentTrait;

    private const BASE = 'https://related.example.com/';
    private const MODEL = 'demo-model';
    private const CURRENT_ROW = 50;
    private const SETTINGS = [FeatureSettings::RELATED_STARTING_POINTS => '20'];
    private const INDEX = 'tx_kesearch_index';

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
        'EXTENSIONS' => [
            'xima_typo3_kesearch_extended' => [
                'embeddingModel' => self::MODEL,
                'embeddingDimensions' => '3',
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutVectorSupport();
        $this->get(CacheManager::class)->getCache('pages')->flush();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/most-searched.csv');
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['CType' => RelatedPagesProcessor::CONTENT_TYPE], ['pid' => 2]);
        $this->insertIndexRow(self::CURRENT_ROW, 2, 'Search');
        $this->writeSite('main', 1, self::BASE, self::SETTINGS);
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $this->embed(self::CURRENT_ROW, 0);
    }

    #[Test]
    public function listsTheMostSimilarPagesAfterTheEditorialLinksUpToTheLimit(): void
    {
        $this->embed(1, 30);
        $this->embed(2, 10);
        $this->embed(3, 20);
        $this->embed(4, 40);
        self::assertSame(['Castle museum', 'Concerts', 'Harbour tour', 'Lighthouse walk'], $this->links(self::BASE . 'search'));

        $this->updateElement(['tx_ximatypo3kesearchextended_pages' => '7,3', 'tx_ximatypo3kesearchextended_limit' => 4]);
        $this->flushPageCache();
        self::assertSame(['Market hall', 'Harbour tour', 'Castle museum', 'Concerts'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function comparesTheAverageOfAllChunksOfThePage(): void
    {
        $this->get(EmbeddingRepository::class)->replaceChunks(self::CURRENT_ROW, $this->contentHash(self::CURRENT_ROW), [$this->vector(0), $this->vector(80)]);
        $this->embed(1, 5);
        $this->embed(2, 40);
        $this->embed(3, 85);
        $this->embed(4, 60);

        self::assertSame(['Castle museum', 'Lighthouse walk'], array_slice($this->links(self::BASE . 'search'), 0, 2));
    }

    #[Test]
    public function showsOnlyEditorialLinksWithoutStartingPointsInsideTheSite(): void
    {
        $this->embed(1, 10);
        $this->updateElement(['tx_ximatypo3kesearchextended_pages' => '4']);

        $this->writeSite('main', 1, self::BASE, []);
        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));

        $this->writeSite('other', 50, 'https://other.example.com/', []);
        $this->writeSite('main', 1, self::BASE, [FeatureSettings::RELATED_STARTING_POINTS => '60']);
        $this->flushPageCache();
        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function showsOnlyEditorialLinksWhileThePageHasNoEmbeddingOfTheConfiguredModel(): void
    {
        $this->embed(1, 10);
        $this->updateElement(['tx_ximatypo3kesearchextended_pages' => '4']);
        $this->get(EmbeddingRepository::class)->replaceChunks(self::CURRENT_ROW, $this->contentHash(self::CURRENT_ROW), [new Embedding([1.0, 0.0, 0.0], 'other-model')]);

        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function leavesOutPagesBeyondTheMaximumDistance(): void
    {
        $this->embed(1, 60);
        $this->embed(2, 10);
        $extensionConfiguration = $this->get(ExtensionConfiguration::class);
        $settings = $extensionConfiguration->get(EmbeddingConfiguration::EXTENSION_KEY);
        // The frontend request reads the settings file again.
        $extensionConfiguration->set(EmbeddingConfiguration::EXTENSION_KEY, ['semanticMaxDistance' => '0.1'] + $settings);
        try {
            self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
        } finally {
            $extensionConfiguration->set(EmbeddingConfiguration::EXTENSION_KEY, $settings);
        }
    }

    #[Test]
    public function listsPagesOnlyAndNoOtherRecords(): void
    {
        $this->embed(1, 20);
        $this->embed(2, 10);
        $this->updateIndex(2, ['type' => 'news']);

        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function listsPagesInTheLanguageOfThePage(): void
    {
        $this->insertIndexRow(51, 2, 'Suche', 1);
        $this->embed(51, 0);
        $this->embed(2, 5);
        $this->embed(9, 10);

        self::assertSame(['Hafenrundfahrt'], $this->links(self::BASE . 'de/suche'));
        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function leavesOutPagesOfOtherSites(): void
    {
        $this->writeSite('other', 50, 'https://other.example.com/', []);
        $this->insertIndexRow(51, 52, 'Opera house');
        $this->embed(51, 5);
        $this->embed(1, 10);

        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function showsProtectedPagesOnlyToMembersOfTheirGroup(): void
    {
        $this->embed(7, 10);
        $this->embed(1, 20);

        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));
        self::assertSame(['Member lounge', 'Harbour tour'], $this->links(self::BASE . 'search', (new InternalRequestContext())->withFrontendUserId(1)));
    }

    /**
     * @return array<string, array{int, array<string, int|string>}>
     */
    public static function restrictionsSinceTheLastIndexingRun(): array
    {
        return [
            'hidden' => [4, ['hidden' => 1]],
            'deleted' => [4, ['deleted' => 1]],
            'user group' => [4, ['fe_group' => '1']],
            'not started' => [4, ['starttime' => 2000000000]],
            'ended' => [4, ['endtime' => 1000000000]],
            'folder' => [4, ['doktype' => 254]],
        ];
    }

    /**
     * @param array<string, int|string> $restriction
     */
    #[Test]
    #[DataProvider('restrictionsSinceTheLastIndexingRun')]
    public function checksTheVisibilityOfEveryPageLive(int $pageId, array $restriction): void
    {
        $this->embed(1, 20);
        $this->embed(2, 10);
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', $restriction, ['uid' => $pageId]);

        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function checksRestrictedParentPagesLive(): void
    {
        $this->embed(1, 20);
        $this->embed(8, 10);

        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function takesTitlesFromThePageAndNotFromTheIndex(): void
    {
        $this->updateIndex(2, ['title' => 'Confidential title']);
        $this->embed(2, 10);

        $html = $this->render(self::BASE . 'search');

        self::assertStringContainsString('<li><a href="/castle">Castle museum</a></li>', $html);
        self::assertStringNotContainsString('Confidential title', $html);
    }

    #[Test]
    public function escapesTitles(): void
    {
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->update('pages', ['title' => 'Castle <b>museum</b>'], ['uid' => 4]);
        $pages->update('pages', ['nav_title' => 'Harbour <i>tour</i>'], ['uid' => 3]);
        $this->embed(2, 10);
        $this->embed(1, 20);

        self::assertSame(
            ['Castle &lt;b&gt;museum&lt;/b&gt;', 'Harbour &lt;i&gt;tour&lt;/i&gt;'],
            $this->links(self::BASE . 'search'),
        );
    }

    #[Test]
    public function leavesOutPagesOfAFolderWithRestrictedContent(): void
    {
        $this->writeSite('main', 1, self::BASE, [FeatureSettings::RELATED_STARTING_POINTS => '20,1']);
        $this->updateIndex(self::CURRENT_ROW, ['pid' => 1]);
        $this->updateIndex(2, ['pid' => 1]);
        $this->embed(1, 10);
        $this->embed(2, 20);
        $this->includeRestrictedContent();

        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function showsNoSimilarPagesOnAPageOfAFolderWithRestrictedContent(): void
    {
        $this->writeSite('main', 1, self::BASE, [FeatureSettings::RELATED_STARTING_POINTS => '20,1']);
        $this->updateIndex(2, ['pid' => 1]);
        $this->embed(2, 20);
        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));

        $this->includeRestrictedContent();
        $this->flushPageCache();

        self::assertSame([], $this->links(self::BASE . 'search'));
    }

    /**
     * After the end of the protection the text of the row is public, but its
     * embedding still comes from the text with the restricted content.
     */
    #[Test]
    public function ignoresEmbeddingsOfAnOlderText(): void
    {
        $this->embed(1, 10);
        $this->embed(2, 20);
        $this->updateIndex(1, ['content' => 'Public text']);
        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));

        $this->updateIndex(self::CURRENT_ROW, ['content' => 'Public text']);
        $this->flushPageCache();
        self::assertSame([], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function oldEmbeddingsTakeNoPlaceFromOtherPages(): void
    {
        $repository = $this->get(EmbeddingRepository::class);
        for ($uid = 1000; $uid < 1200; $uid++) {
            $this->insertIndexRow($uid, $uid, 'Changed page');
            $repository->replaceChunks($uid, 'hash of the text before', [$this->vector(5)]);
        }
        $this->embed(2, 20);

        self::assertSame(['Castle museum'], $this->links(self::BASE . 'search'));
    }

    #[Test]
    public function leavesOutRecordsChangedAfterTheyWereRanked(): void
    {
        $this->embed(1, 10);
        $this->embed(2, 20);
        $this->updateIndex(1, ['content' => 'Public text']);

        self::assertSame([4], $this->get(EmbeddingRepository::class)->findTargetPages([1, 2], EmbeddingRepository::IS_CURRENT));
    }

    #[Test]
    public function followsChangesOfThePagesItChecked(): void
    {
        $this->embed(2, 10);
        $this->embed(1, 20);
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->update('pages', ['hidden' => 1], ['uid' => 4]);
        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));

        $pages->update('pages', ['title' => 'Boat trip'], ['uid' => 3]);
        $this->get(CacheManager::class)->flushCachesInGroupByTag('pages', 'pageId_3');
        self::assertSame(['Boat trip'], $this->links(self::BASE . 'search'));

        $pages->update('pages', ['hidden' => 0], ['uid' => 4]);
        $this->get(CacheManager::class)->flushCachesInGroupByTag('pages', 'pageId_4');
        self::assertSame(['Castle museum', 'Boat trip'], $this->links(self::BASE . 'search'));
    }

    /**
     * @return array<string, array{string, string, list<string>, list<string>}>
     */
    public static function scheduledChanges(): array
    {
        return [
            'page starts' => ['pages', 'starttime', ['Harbour tour'], ['Castle museum', 'Harbour tour']],
            'page ends' => ['pages', 'endtime', ['Castle museum', 'Harbour tour'], ['Harbour tour']],
            'index row starts' => [self::INDEX, 'starttime', ['Harbour tour'], ['Castle museum', 'Harbour tour']],
            'index row ends' => [self::INDEX, 'endtime', ['Castle museum', 'Harbour tour'], ['Harbour tour']],
        ];
    }

    /**
     * @param list<string> $before
     * @param list<string> $after
     */
    #[Test]
    #[DataProvider('scheduledChanges')]
    public function followsPublicationDates(string $table, string $field, array $before, array $after): void
    {
        $this->embed(2, 10);
        $this->embed(1, 20);
        $change = (int)(ceil(time() / 60) * 60) + 600;
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, [$field => $change], ['uid' => $table === 'pages' ? 4 : 2]);
        self::assertSame($before, $this->links(self::BASE . 'search'));
        self::assertGreaterThan(time(), $this->pageCacheExpires());
        self::assertLessThanOrEqual($change, $this->pageCacheExpires());

        $clock = [];
        foreach (['EXEC_TIME', 'SIM_EXEC_TIME', 'SIM_ACCESS_TIME'] as $name) {
            $clock[$name] = $GLOBALS[$name] ?? null;
            $GLOBALS[$name] = $change + 61;
        }
        $context = $this->get(Context::class);
        $date = $context->getAspect('date');
        try {
            $context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . ($change + 61))));
            $this->get(CacheManager::class)->getCache('runtime')->flush();
            self::assertSame($after, $this->links(self::BASE . 'search'));
        } finally {
            foreach ($clock as $name => $value) {
                $GLOBALS[$name] = $value;
            }
            $context->setAspect('date', $date);
        }
    }

    #[Test]
    public function looksForSimilarPagesAgainAfterTheLifetimeOfTheSetting(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS + [FeatureSettings::RELATED_CACHE_LIFETIME => 600]);

        self::assertSame([], $this->links(self::BASE . 'search'));
        self::assertLessThanOrEqual(time() + 600, $this->pageCacheExpires());
    }

    #[Test]
    public function rendersAnAccessibleList(): void
    {
        self::assertStringNotContainsString('<nav', $this->render(self::BASE . 'search'));

        $this->embed(2, 10);
        $this->flushPageCache();
        self::assertStringContainsString('<nav class="kesearch-extended-related" aria-labelledby="c1-related">', $this->render(self::BASE . 'search'));

        $this->updateElement(['header' => '']);
        $this->flushPageCache();
        self::assertStringContainsString('<nav class="kesearch-extended-related" aria-label="Related pages">', $this->render(self::BASE . 'search'));
    }

    #[Test]
    public function canBeRenderedOnEveryPageByTheSitePackage(): void
    {
        $this->writeSite('main', 1, self::BASE, self::SETTINGS, 'page.20 < tt_content.' . RelatedPagesProcessor::CONTENT_TYPE);
        $this->embed(2, 10);
        $this->embed(1, 15);

        self::assertSame(['Harbour tour', 'Search'], $this->links(self::BASE . 'castle'));
    }

    private function embed(int $indexUid, int $degrees): void
    {
        $this->get(EmbeddingRepository::class)->replaceChunks($indexUid, $this->contentHash($indexUid), [$this->vector($degrees)]);
    }

    private function vector(int $degrees): Embedding
    {
        return new Embedding([cos(deg2rad($degrees)), sin(deg2rad($degrees)), 0.0], self::MODEL);
    }

    private function contentHash(int $indexUid): string
    {
        $row = $this->getConnectionPool()->getConnectionForTable(self::INDEX)
            ->select(['title', 'content'], self::INDEX, ['uid' => $indexUid])->fetchAssociative();
        self::assertIsArray($row);

        return hash('sha256', $row['title'] . "\0" . $row['content']);
    }

    private function insertIndexRow(int $uid, int $pageId, string $title, int $language = 0): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)->insert(self::INDEX, [
            'uid' => $uid,
            'pid' => 20,
            'title' => $title,
            'content' => $title,
            'type' => 'page',
            'targetpid' => (string)$pageId,
            'language' => $language,
            'fe_group' => '',
        ]);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function updateIndex(int $uid, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::INDEX)->update(self::INDEX, $values, ['uid' => $uid]);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function updateElement(array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', $values, ['uid' => 1]);
    }

    private function flushPageCache(): void
    {
        $this->get(CacheManager::class)->getCache('pages')->flush();
    }

    private function pageCacheExpires(): int
    {
        return (int)$this->getConnectionPool()->getConnectionForTable('cache_pages')->select(['expires'], 'cache_pages')->fetchOne();
    }
}
