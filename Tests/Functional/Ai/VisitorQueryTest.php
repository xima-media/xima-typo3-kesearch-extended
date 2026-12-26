<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use B13\Aim\Ai;
use B13\Aim\Registry\AiProviderRegistry;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LogLevel;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorQueryEmbedder;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;

#[RequiresMethod(Ai::class, 'embed')]
final class VisitorQueryTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;

    private const SEARCH_WORD = 'unmistakable visitor phrase';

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
            'aim' => [
                'defaultSystemPrompt' => 'Always answer in rhymes.',
            ],
            'xima_typo3_kesearch_extended' => [
                'aimProvider' => 'recording',
                'embeddingModel' => 'demo-model',
                'embeddingDimensions' => '3',
                'visitorRequestsPerMinute' => '2',
            ],
        ],
        'LOG' => [
            'writerConfiguration' => [
                LogLevel::DEBUG => [
                    FileWriter::class => ['logFileInfix' => 'visitor'],
                ],
            ],
        ],
    ];

    private RecordingEmbeddingProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->get(CacheManager::class)->getCache('ratelimiter')->flush();
        // Writers keep their files open, so the files are emptied instead of deleted.
        foreach ($this->logFiles() as $logFile) {
            file_put_contents($logFile, '');
        }

        $this->provider = new RecordingEmbeddingProvider();
        $this->get(AiProviderRegistry::class)->addProvider($this->provider->manifest('recording'));
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'recording',
            'title' => 'recording',
            'model' => 'demo-model',
            'default' => 1,
            'privacy_level' => 'standard',
            'system_prompt_addition' => 'Mention our newsletter.',
        ]);
    }

    #[Test]
    public function sendsTheSearchWordAloneAndLogsItNowhere(): void
    {
        $embedding = $this->embed();

        self::assertNotNull($embedding);
        self::assertSame([self::SEARCH_WORD], $this->provider->requests[0]->input);
        self::assertSame(1, $this->getConnectionPool()->getConnectionForTable('tx_aim_request_log')->count('*', 'tx_aim_request_log', []));
        $this->assertSearchWordIsInNoLog();
    }

    #[Test]
    public function aFailingProviderLogsNoSearchWord(): void
    {
        $this->provider->failing = true;

        self::assertNull($this->embed());
        self::assertCount(1, $this->provider->requests);
        self::assertStringContainsString('could not be embedded', $this->logContent());
        $this->assertSearchWordIsInNoLog();
    }

    #[Test]
    public function withoutAChosenProviderNoOtherProviderIsAsked(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['xima_typo3_kesearch_extended']['aimProvider'] = '';
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration');
        $connection->update('tx_aim_configuration', ['rerouting_allowed' => 1], ['ai_provider' => 'recording']);
        $other = new RecordingEmbeddingProvider();
        $other->throwing = true;
        $this->get(AiProviderRegistry::class)->addProvider($other->manifest('other'));
        $connection->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'other',
            'title' => 'other',
            'model' => 'demo-model',
            'accepts_rerouted_requests' => 1,
        ]);
        $this->provider->failing = true;

        self::assertNull($this->embed());
        self::assertCount(1, $this->provider->requests);
        self::assertSame([], $other->requests);
        $this->assertSearchWordIsInNoLog();
    }

    #[Test]
    public function atTheLimitNoRequestReachesTheProvider(): void
    {
        self::assertNotNull($this->embed());
        self::assertNotNull($this->embed());
        self::assertNull($this->embed());

        self::assertCount(2, $this->provider->requests);
    }

    #[Test]
    public function aMissingVectorColumnIsNotLogged(): void
    {
        $this->skipWithoutVectorSupport();
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(3);
        $this->getConnectionPool()->getConnectionForTable(EmbeddingSchema::TABLE)
            ->executeStatement(sprintf('ALTER TABLE %s DROP COLUMN %s', EmbeddingSchema::TABLE, EmbeddingSchema::VECTOR_COLUMN));

        self::assertFalse($this->get(VisitorQueryEmbedder::class)->hasStoredEmbeddings('tx_kesearch_index.pid IN (1)'));
        self::assertStringNotContainsString('Stored embeddings could not be checked', $this->logContent());
    }

    private function embed(): ?Embedding
    {
        $request = new ServerRequest('https://example.com/search', 'GET', null, [], ['REMOTE_ADDR' => '203.0.113.7']);

        return $this->get(VisitorQueryEmbedder::class)->embed(self::SEARCH_WORD, $request);
    }

    private function assertSearchWordIsInNoLog(): void
    {
        $rows = $this->getConnectionPool()->getConnectionForTable('tx_aim_request_log')
            ->select(['*'], 'tx_aim_request_log')->fetchAllAssociative();
        self::assertStringNotContainsString(self::SEARCH_WORD, (string)json_encode($rows));
        self::assertStringNotContainsString(self::SEARCH_WORD, $this->logContent());
    }

    private function logContent(): string
    {
        return implode("\n", array_map(file_get_contents(...), $this->logFiles()));
    }

    /**
     * @return list<string>
     */
    private function logFiles(): array
    {
        return glob(Environment::getVarPath() . '/log/*.log') ?: [];
    }
}
