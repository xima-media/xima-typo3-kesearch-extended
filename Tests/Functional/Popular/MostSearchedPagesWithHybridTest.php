<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Popular;

use B13\Aim\Ai;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\ProbeEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;

/**
 * The index records have embeddings, so a search of the hybrid search would
 * ask the provider.
 */
#[RequiresMethod(Ai::class, 'embed')]
final class MostSearchedPagesWithHybridTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;
    use MostSearchedSiteTrait;

    private const BASE = 'https://most-searched.example.com/';

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/aim_probe',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'xima_typo3_kesearch_extended' => [
                'aimProvider' => 'probe',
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/most-searched.csv');
        $cacheManager = $this->get(CacheManager::class);
        $cacheManager->getCache('ratelimiter')->flush();
        $cacheManager->getCache('xima_typo3_kesearch_extended_most_searched')->flush();

        $this->provider = new RecordingEmbeddingProvider();
        $this->provider->vector = [1.0, 0.0, 0.0];
        ProbeEmbeddingProvider::$recorder = $this->provider;
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'probe',
            'title' => 'probe',
            'model' => 'demo-model',
            'default' => 1,
        ]);
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $this->get(EmbeddingRepository::class)->replaceChunks(2, 'hash', [new Embedding([1.0, 0.0, 0.0], 'demo-model')]);
    }

    protected function tearDown(): void
    {
        ProbeEmbeddingProvider::$recorder = null;
        parent::tearDown();
    }

    #[Test]
    public function sendsNoSearchPhraseToTheAiProvider(): void
    {
        $this->writeSite('main', 1, self::BASE, [
            FeatureSettings::HYBRID => true,
            FeatureSettings::MOST_SEARCHED_STARTING_POINTS => '20',
            FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => 2,
        ]);
        $this->search('harbour tour', [1, 2]);

        self::assertSame(['Harbour tour'], $this->links(self::BASE . 'search'));
        self::assertSame([], $this->provider->requests);
    }
}
