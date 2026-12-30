<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Hybrid;

use B13\Aim\Ai;
use B13\Aim\Registry\AiProviderRegistry;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Service\SearchService;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion\RestrictedContentTrait;

/**
 * The search vector points along the first axis, so the closer a stored vector is
 * to it, the more similar the record. Every record the visitor may not see is
 * closest of all, so a missing restriction puts it into the results.
 */
#[RequiresMethod(Ai::class, 'embed')]
final class HybridResultsTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;
    use RestrictedContentTrait;
    use SearchIndexTrait;
    use SiteTrait;

    private const SEARCH_WORD = 'notebook';

    private const TYPE_FILTER = 1;

    private const VECTORS = [
        1 => [0.0, 1.0, 0.0],
        2 => [0.0, 1.0, 0.0],
        3 => [0.9, 0.1, 0.0],
        4 => [0.7, 0.3, 0.0],
        5 => [1.0, 0.0, 0.0],
        6 => [1.0, 0.0, 0.0],
        7 => [1.0, 0.0, 0.0],
        8 => [1.0, 0.0, 0.0],
        9 => [1.0, 0.0, 0.0],
    ];

    private const KEYWORD_RESULTS = ['Notebook fair', 'Notebook sleeve'];

    protected array $coreExtensionsToLoad = [
        'typo3/cms-backend',
    ];

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'xima_typo3_kesearch_extended' => [
                'aimProvider' => 'recording',
                'embeddingModel' => 'demo-model',
                'embeddingDimensions' => '3',
            ],
        ],
    ];

    private RecordingEmbeddingProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutVectorSupport();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/hybrid.csv');
        $this->get(CacheManager::class)->getCache('ratelimiter')->flush();

        $this->provider = new RecordingEmbeddingProvider();
        $this->provider->vector = [1.0, 0.0, 0.0];
        $this->get(AiProviderRegistry::class)->addProvider($this->provider->manifest('recording'));
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'recording',
            'title' => 'recording',
            'model' => 'demo-model',
            'default' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        $context = $this->get(Context::class);
        $context->setAspect('frontend.user', new UserAspect());
        $context->setAspect('language', new LanguageAspect());
        parent::tearDown();
    }

    #[Test]
    public function withoutTheSettingTheKeywordSearchAnswersAlone(): void
    {
        $this->storeVectors();
        $this->enableHybrid(false);

        self::assertSame(self::KEYWORD_RESULTS, array_keys($this->searchResults(self::SEARCH_WORD)));
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function nearestRecordsJoinTheKeywordResultsByRank(): void
    {
        $this->storeVectors();
        $this->enableHybrid();

        $result = $this->get(SearchService::class)->search($this->request());

        self::assertSame(
            ['Notebook fair', 'Portable computer', 'Notebook sleeve', 'Travel guide'],
            array_column($result->getResults(), 'title'),
        );
        self::assertSame(4, $result->getTotalCount());
    }

    #[Test]
    public function additionalSearchColumnsKeepTheSemanticResults(): void
    {
        $this->storeVectors();
        $this->enableHybrid(keywords: true);

        self::assertSame(
            ['Notebook fair', 'Portable computer', 'Notebook sleeve', 'Travel guide'],
            array_keys($this->searchResults(self::SEARCH_WORD)),
        );
    }

    #[Test]
    public function pinnedResultsComeBeforeKeywordAndSemanticResults(): void
    {
        $this->storeVectors();
        $this->enableHybrid();
        $index = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        foreach ([4, 5, 14] as $uid) {
            $index->update('tx_kesearch_index', ['targetpid' => 100 + $uid], ['uid' => $uid]);
        }
        $this->getConnectionPool()->getConnectionForTable(PinnedResultRepository::TABLE)
            ->insert(PinnedResultRepository::TABLE, ['pid' => 20, 'phrases' => self::SEARCH_WORD, 'records' => 'pages_114,pages_105,pages_104']);

        $result = $this->get(SearchService::class)->search($this->request());

        self::assertSame(
            ['Garden', 'Travel guide', 'Notebook fair', 'Portable computer', 'Notebook sleeve'],
            array_column($result->getResults(), 'title'),
        );
        self::assertSame(5, $result->getTotalCount());
    }

    #[Test]
    public function anotherSortingStaysAndCoversBothLists(): void
    {
        $this->storeVectors();
        $this->enableHybrid();

        $result = $this->get(SearchService::class)->search($this->request(sorting: 'sortdate desc'));

        self::assertSame(
            ['Travel guide', 'Portable computer', 'Notebook sleeve', 'Notebook fair'],
            array_column($result->getResults(), 'title'),
        );
    }

    #[Test]
    public function protectedScheduledTranslatedAndForeignRecordsStayOut(): void
    {
        $this->storeVectors();
        $this->enableHybrid(semanticResults: 10);

        $titles = array_keys($this->searchResults(self::SEARCH_WORD));
        sort($titles);

        self::assertSame(['Notebook fair', 'Notebook sleeve', 'Portable computer', 'Travel guide'], $titles);
    }

    #[Test]
    public function pagesOfFoldersWithRestrictedContentStayInTheResultList(): void
    {
        $this->storeVectors();
        $this->enableHybrid();
        $this->includeRestrictedContent();

        self::assertSame(
            ['Notebook fair', 'Portable computer', 'Notebook sleeve', 'Travel guide'],
            array_keys($this->searchResults(self::SEARCH_WORD)),
        );
    }

    #[Test]
    public function membersFindTheirRecords(): void
    {
        $this->storeVectors();
        $this->enableHybrid();
        $this->get(Context::class)->setAspect('frontend.user', new UserAspect(null, [0, -2, 1]));

        self::assertContains('Members area', array_keys($this->searchResults(self::SEARCH_WORD)));
    }

    #[Test]
    public function translationsAreFoundInTheirLanguage(): void
    {
        $this->storeVectors();
        $this->enableHybrid();
        $this->get(Context::class)->setAspect('language', new LanguageAspect(1));

        self::assertSame(['Reisecomputer'], array_keys($this->searchResults(self::SEARCH_WORD)));
    }

    #[Test]
    public function facetsFilterAndCountBothLists(): void
    {
        $this->storeVectors();
        $this->enableHybrid();
        $filter = [self::TYPE_FILTER => 'product'];

        $titles = array_keys($this->searchResults(self::SEARCH_WORD, $filter));
        sort($titles);

        self::assertSame(['Notebook sleeve', 'Portable computer'], $titles);
        self::assertSame(['event' => 2, 'product' => 2], $this->tagCounts(self::SEARCH_WORD));
        self::assertSame(['product' => 2], $this->tagCounts(self::SEARCH_WORD, $filter));
    }

    #[Test]
    public function filterOptionCountsMatchTheResultsOfTheOption(): void
    {
        $this->storeVectors();
        $this->get(EmbeddingRepository::class)->replaceChunks(12, 'hash', [new Embedding([0.8, 0.2, 0.0], 'demo-model')]);
        $this->enableHybrid();

        $tagCounts = $this->tagCounts(self::SEARCH_WORD);

        self::assertSame(['event' => 1, 'product' => 3], $tagCounts);
        foreach ($tagCounts as $tag => $count) {
            self::assertCount($count, $this->searchResults(self::SEARCH_WORD, [self::TYPE_FILTER => $tag]), $tag);
        }
    }

    #[Test]
    public function theProviderIsAskedOncePerSearchWord(): void
    {
        $this->storeVectors();
        $this->enableHybrid();

        $this->searchResults(self::SEARCH_WORD);
        $this->tagCounts(self::SEARCH_WORD);
        $this->tagCounts(self::SEARCH_WORD, [self::TYPE_FILTER => 'product']);

        self::assertCount(1, $this->provider->requests);
        self::assertSame([self::SEARCH_WORD], $this->provider->requests[0]->input);
    }

    #[Test]
    public function theRankingFactorWeightsBothLists(): void
    {
        $this->storeVectors();
        $connection = $this->getConnectionPool()->getConnectionForTable(EmbeddingRepository::INDEX_TABLE);
        foreach ([2, 4] as $uid) {
            $connection->update(EmbeddingRepository::INDEX_TABLE, ['tx_ximatypo3kesearchextended_ranking' => 5.0], ['uid' => $uid]);
        }

        $this->enableHybrid(rankingFactor: false);
        self::assertSame(
            ['Notebook fair', 'Portable computer', 'Notebook sleeve', 'Travel guide'],
            array_keys($this->searchResults(self::SEARCH_WORD)),
        );

        $this->enableHybrid();
        self::assertSame(
            ['Notebook sleeve', 'Travel guide', 'Notebook fair', 'Portable computer'],
            array_keys($this->searchResults(self::SEARCH_WORD)),
        );
    }

    #[Test]
    public function freshnessWeightsBothLists(): void
    {
        $this->storeVectors();
        $now = (int)$this->get(Context::class)->getPropertyFromAspect('date', 'timestamp');
        $connection = $this->getConnectionPool()->getConnectionForTable(EmbeddingRepository::INDEX_TABLE);
        foreach ([2, 4] as $uid) {
            $connection->update(EmbeddingRepository::INDEX_TABLE, ['sortdate' => $now], ['uid' => $uid]);
        }

        $this->enableHybrid(freshness: ['page half-life=30 minimum=0.1']);

        self::assertSame(
            ['Notebook sleeve', 'Travel guide', 'Notebook fair', 'Portable computer'],
            array_keys($this->searchResults(self::SEARCH_WORD)),
        );
    }

    #[Test]
    public function withoutStoredEmbeddingsTheProviderIsNotAsked(): void
    {
        $this->enableHybrid();

        self::assertSame(self::KEYWORD_RESULTS, array_keys($this->searchResults(self::SEARCH_WORD)));
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function embeddingsOfAnotherModelOrOutsideTheScopeDoNotAskTheProvider(): void
    {
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $repository = $this->get(EmbeddingRepository::class);
        $repository->replaceChunks(1, 'hash', [new Embedding(self::VECTORS[1], 'other-model')]);
        // 8 is German, 9 belongs to the other storage.
        $repository->replaceChunks(8, 'hash', [new Embedding(self::VECTORS[8], 'demo-model')]);
        $repository->replaceChunks(9, 'hash', [new Embedding(self::VECTORS[9], 'demo-model')]);
        $this->enableHybrid();

        self::assertSame(self::KEYWORD_RESULTS, array_keys($this->searchResults(self::SEARCH_WORD)));
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function aFailingProviderLeavesTheKeywordSearch(): void
    {
        $this->storeVectors();
        $this->enableHybrid();
        $this->provider->failing = true;

        self::assertSame(self::KEYWORD_RESULTS, array_keys($this->searchResults(self::SEARCH_WORD)));
        self::assertCount(1, $this->provider->requests);
    }

    #[Test]
    public function aMissingVectorColumnLeavesTheKeywordSearch(): void
    {
        $this->storeVectors();
        $this->getConnectionPool()->getConnectionForTable(EmbeddingSchema::TABLE)
            ->executeStatement(sprintf('ALTER TABLE %s DROP COLUMN %s', EmbeddingSchema::TABLE, EmbeddingSchema::VECTOR_COLUMN));
        $this->enableHybrid();

        self::assertSame(self::KEYWORD_RESULTS, array_keys($this->searchResults(self::SEARCH_WORD)));
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function theDistanceCutoffDropsDistantRecords(): void
    {
        $this->storeVectors();
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['xima_typo3_kesearch_extended']['semanticMaxDistance'] = '0.05';
        $this->enableHybrid();

        $titles = array_keys($this->searchResults(self::SEARCH_WORD));
        sort($titles);

        self::assertSame(['Notebook fair', 'Notebook sleeve', 'Portable computer'], $titles);
    }

    private function storeVectors(): void
    {
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $repository = $this->get(EmbeddingRepository::class);
        foreach (self::VECTORS as $indexUid => $vector) {
            $repository->replaceChunks($indexUid, 'hash', [new Embedding($vector, 'demo-model')]);
        }
    }

    /**
     * @param list<string> $freshness
     */
    private function enableHybrid(bool $enabled = true, int $semanticResults = 2, bool $rankingFactor = true, bool $keywords = false, array $freshness = []): void
    {
        $this->setRequestSite($this->createSite(
            sprintf('hybrid-%d-%d-%d-%d-%d', $enabled, $semanticResults, $rankingFactor, $keywords, $freshness !== []),
            1,
            [
                FeatureSettings::HYBRID => $enabled,
                FeatureSettings::HYBRID_SEMANTIC_RESULTS => $semanticResults,
                FeatureSettings::RANKING_FACTOR => $rankingFactor,
                FeatureSettings::BOOST_KEYWORDS => $keywords,
                FeatureSettings::FRESHNESS_TYPES => $freshness,
            ],
        ));
    }

    private function request(string $sorting = 'score desc'): SearchRequest
    {
        return SearchRequest::fromArray([
            'searchWord' => self::SEARCH_WORD,
            'startingPoints' => '20',
            'conf' => [
                'resultsPerPage' => 10,
                'filters' => '',
                'hiddenfilters' => '',
                'sortByAdmin' => $sorting,
                'sortWithoutSearchword' => 'sortdate desc',
            ],
        ]);
    }
}
