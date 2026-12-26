<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Hybrid;

use B13\Aim\Ai;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\AnswerSourcesTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete\AutocompleteSiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\ProbeEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;

/**
 * No title contains the question, so every source is a semantic result. The
 * question vector points along the first axis, and every record the visitor may
 * not see is closest of all.
 */
#[RequiresMethod(Ai::class, 'embed')]
final class SemanticAnswerSourcesTest extends FunctionalTestCase
{
    use AnswerSourcesTrait;
    use AutocompleteSiteTrait;
    use EmbeddingIndexTrait;

    private const BASE = 'https://autocomplete.example.com/';

    private const QUESTION = 'Which laptop suits travellers?';

    private const VECTORS = [
        2 => [1.0, 0.0, 0.0],
        4 => [1.0, 0.0, 0.0],
        5 => [1.0, 0.0, 0.0],
        6 => [1.0, 0.0, 0.0],
        7 => [1.0, 0.0, 0.0],
        10 => [0.9, 0.1, 0.0],
        1 => [0.7, 0.3, 0.0],
        3 => [0.5, 0.5, 0.0],
        8 => [0.0, 1.0, 0.0],
    ];

    private const SETTINGS = [
        FeatureSettings::HYBRID => true,
        FeatureSettings::ANSWER_STARTING_POINTS => '20,60',
        FeatureSettings::ANSWER_MAX_SOURCES => 20,
    ];

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../../Fixtures/Extensions/aim_probe',
        __DIR__ . '/../../Fixtures/Extensions/answer_sources_probe',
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutVectorSupport();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/autocomplete.csv');
        $this->get(CacheManager::class)->getCache('ratelimiter')->flush();

        $provider = new RecordingEmbeddingProvider();
        $provider->vector = [1.0, 0.0, 0.0];
        ProbeEmbeddingProvider::$recorder = $provider;
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'probe',
            'title' => 'probe',
            'model' => 'demo-model',
            'default' => 1,
        ]);

        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $repository = $this->get(EmbeddingRepository::class);
        foreach (self::VECTORS as $indexUid => $vector) {
            $repository->replaceChunks($indexUid, 'hash', [new Embedding($vector, 'demo-model')]);
        }
        $this->writeSite('autocomplete', 1, self::BASE, self::SETTINGS);
    }

    protected function tearDown(): void
    {
        ProbeEmbeddingProvider::$recorder = null;
        parent::tearDown();
    }

    #[Test]
    public function protectedScheduledExpiredAndForeignRecordsAreNoSources(): void
    {
        self::assertSame(
            ['Notebook bag', 'Notebook fair', 'Travel notebook', 'Notebook guide'],
            array_column($this->sources(self::BASE, self::QUESTION), 'title'),
        );
    }

    #[Test]
    public function membersGetTheRecordsOfTheirGroup(): void
    {
        self::assertSame(
            ['Notebook members', 'Notebook bag', 'Notebook fair', 'Travel notebook', 'Notebook guide'],
            array_column($this->sources(self::BASE, self::QUESTION, (new InternalRequestContext())->withFrontendUserId(1)), 'title'),
        );
    }

    #[Test]
    public function recordsOfAnotherLanguageAreNoSources(): void
    {
        self::assertSame(['Notebook-Messe', 'Notebook guide'], array_column($this->sources(self::BASE . 'de/', self::QUESTION), 'title'));
    }
}
