<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Autocomplete;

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
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete\AutocompleteSiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\ProbeEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;

/**
 * The input vector points along the first axis. Every record the visitor may not see
 * is closest of all, so a missing restriction puts it into the suggestions.
 */
#[RequiresMethod(Ai::class, 'embed')]
final class SemanticAutocompleteTest extends FunctionalTestCase
{
    use AutocompleteSiteTrait;
    use EmbeddingIndexTrait;

    private const BASE = 'https://autocomplete.example.com/';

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

    private const ENABLED = [
        FeatureSettings::AUTOCOMPLETE => true,
        FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '20',
        FeatureSettings::AUTOCOMPLETE_MAX_SUGGESTIONS => 4,
        FeatureSettings::AUTOCOMPLETE_SEMANTIC => true,
    ];

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../../Fixtures/Extensions/aim_probe',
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
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/autocomplete.csv');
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
    }

    protected function tearDown(): void
    {
        ProbeEmbeddingProvider::$recorder = null;
        parent::tearDown();
    }

    #[Test]
    public function withoutTheSettingOnlyTitlesAreSuggested(): void
    {
        $this->storeVectors();
        $this->writeSite('autocomplete', 1, self::BASE, [FeatureSettings::AUTOCOMPLETE_SEMANTIC => false] + self::ENABLED);

        self::assertSame([], $this->titles(self::BASE, 'laptop'));
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function suggestsTheNearestRecordsTheVisitorMayOpen(): void
    {
        $this->storeVectors();
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(
            [
                ['title' => 'Notebook bag', 'type' => 'page', 'url' => self::BASE . 'bag'],
                ['title' => 'Notebook fair', 'type' => 'page', 'url' => self::BASE . 'fair'],
                ['title' => 'Travel notebook', 'type' => 'page', 'url' => self::BASE . 'travel-notebook'],
                ['title' => 'Notebook guide', 'type' => 'page', 'url' => self::BASE . 'guide'],
            ],
            $this->suggest(self::BASE, 'laptop'),
        );
        self::assertCount(1, $this->provider->requests);
        self::assertSame(['laptop'], $this->provider->requests[0]->input);
    }

    #[Test]
    public function suggestsTheNearestRecordsOfTheRequestedLanguage(): void
    {
        $this->storeVectors();
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(['Notebook-Messe', 'Notebook guide'], $this->titles(self::BASE . 'de/', 'laptop'));
    }

    #[Test]
    public function suggestsProtectedRecordsOnlyToMembersOfTheGroup(): void
    {
        $this->storeVectors();
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(
            ['Notebook members', 'Notebook bag', 'Notebook fair', 'Travel notebook'],
            $this->titles(self::BASE, 'laptop', (new InternalRequestContext())->withFrontendUserId(1)),
        );
    }

    #[Test]
    public function fillsOnlyTheSlotsTheTitleMatchesLeaveFree(): void
    {
        $this->storeVectors();
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(['Travel notebook', 'Notebook bag', 'Notebook fair', 'Notebook guide'], $this->titles(self::BASE, 'travel'));
        self::assertSame(['Notebook bag', 'Notebook fair', 'Notebook guide', 'Notebook stand'], $this->titles(self::BASE, 'note'));
        self::assertSame(['travel'], $this->provider->requests[0]->input);
        self::assertCount(1, $this->provider->requests);
    }

    #[Test]
    public function withoutStoredEmbeddingsTheProviderIsNotAsked(): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame([], $this->titles(self::BASE, 'laptop'));
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function embeddingsOfAnotherModelOrOutsideTheScopeDoNotAskTheProvider(): void
    {
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $repository = $this->get(EmbeddingRepository::class);
        $repository->replaceChunks(1, 'hash', [new Embedding(self::VECTORS[1], 'other-model')]);
        // 7 belongs to the other site, 3 is English only.
        $repository->replaceChunks(3, 'hash', [new Embedding(self::VECTORS[3], 'demo-model')]);
        $repository->replaceChunks(7, 'hash', [new Embedding(self::VECTORS[7], 'demo-model')]);
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame([], $this->titles(self::BASE . 'de/', 'laptop'));
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function aFailingProviderLeavesTheTitleMatches(): void
    {
        $this->storeVectors();
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);
        $this->provider->failing = true;

        self::assertSame(['Travel notebook'], $this->titles(self::BASE, 'travel'));
        self::assertSame([], $this->titles(self::BASE, 'laptop'));
        self::assertCount(2, $this->provider->requests);
    }

    #[Test]
    public function aMissingVectorColumnLeavesTheTitleMatches(): void
    {
        // Tests share the database schema, so an earlier test may have added the column.
        if ($this->get(EmbeddingSchema::class)->vectorColumnDimensions() !== null) {
            $this->getConnectionPool()->getConnectionForTable(EmbeddingSchema::TABLE)
                ->executeStatement(sprintf('ALTER TABLE %s DROP COLUMN %s', EmbeddingSchema::TABLE, EmbeddingSchema::VECTOR_COLUMN));
        }
        $this->writeSite('autocomplete', 1, self::BASE, self::ENABLED);

        self::assertSame(['Travel notebook'], $this->titles(self::BASE, 'travel'));
    }

    private function storeVectors(): void
    {
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $repository = $this->get(EmbeddingRepository::class);
        foreach (self::VECTORS as $indexUid => $vector) {
            $repository->replaceChunks($indexUid, 'hash', [new Embedding($vector, 'demo-model')]);
        }
    }
}
