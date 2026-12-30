<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Quality;

use B13\Aim\Ai;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationChecker;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationRepository;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationResult;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\ProbeEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;

/**
 * No title contains the phrases, so only the semantic part finds page 4.
 */
#[RequiresMethod(Ai::class, 'embed')]
final class ExpectationsWithHybridTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;
    use SiteTrait;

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
                'visitorRequestsPerMinute' => '1',
            ],
        ],
    ];

    private RecordingEmbeddingProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutVectorSupport();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/autocomplete.csv');
        $this->get(CacheManager::class)->getCache('ratelimiter')->flush();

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
        $this->createSite('main', 1, [FeatureSettings::HYBRID => true]);
    }

    protected function tearDown(): void
    {
        ProbeEmbeddingProvider::$recorder = null;
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function sendsEveryPhraseOnceAndIsNotStoppedByTheVisitorLimit(): void
    {
        $this->get(EmbeddingRepository::class)->replaceChunks(3, 'hash', [new Embedding([1.0, 0.0, 0.0], 'demo-model')]);
        $this->expect('journey computer', ['record' => 'pages_4']);
        $this->expect('journey computer', ['record' => 'pages_3', 'absent' => 1]);
        $this->expect('journey computer', ['record' => 'pages_4', 'user_groups' => '1']);
        $this->expect('mobile workplace', ['record' => 'pages_4']);

        self::assertSame([1, null, 1, 1], $this->positions());
        self::assertSame([['journey computer'], ['mobile workplace']], array_column($this->provider->requests, 'input'));
    }

    #[Test]
    public function sendsAPhraseOnlyOnceIfTheProviderFails(): void
    {
        $this->get(EmbeddingRepository::class)->replaceChunks(3, 'hash', [new Embedding([1.0, 0.0, 0.0], 'demo-model')]);
        $this->provider->failing = true;
        $this->expect('journey computer', ['record' => 'pages_4']);
        $this->expect('journey computer', ['record' => 'pages_4', 'user_groups' => '1']);

        self::assertSame([null, null], $this->positions());
        self::assertCount(1, $this->provider->requests);
    }

    #[Test]
    public function sendsNothingWithoutEmbeddings(): void
    {
        $this->expect('journey computer', ['record' => 'pages_4']);

        self::assertSame([null], $this->positions());
        self::assertSame([], $this->provider->requests);
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function expect(string $phrase, array $columns): void
    {
        $this->getConnectionPool()->getConnectionForTable(ExpectationRepository::TABLE)
            ->insert(ExpectationRepository::TABLE, $columns + ['pid' => 20, 'phrase' => $phrase, 'max_position' => 1]);
    }

    /**
     * @return list<?int>
     */
    private function positions(): array
    {
        return array_map(static fn (ExpectationResult $result): ?int => $result->position, $this->get(ExpectationChecker::class)->check());
    }
}
