<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index;

use B13\Aim\Ai;
use B13\Aim\Registry\AiProviderRegistry;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseEmbeddingsCommand;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;

#[RequiresMethod(Ai::class, 'embed')]
final class SynchroniseEmbeddingsCommandTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;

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
                'aimProvider' => 'demo',
                'embeddingModel' => 'demo-model',
                'embeddingDimensions' => '3',
            ],
        ],
    ];

    private RecordingEmbeddingProvider $aimProvider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutVectorSupport();
        $this->aimProvider = new RecordingEmbeddingProvider();
        $this->get(AiProviderRegistry::class)->addProvider($this->aimProvider->manifest('demo'));
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'ai_provider' => 'demo',
            'title' => 'demo',
            'model' => 'demo-model',
            'default' => 1,
        ]);
    }

    #[Test]
    public function embedsThroughAimAndOnlyOnce(): void
    {
        $uid = $this->createIndexRecord('Library', 'The library lends books and games.');

        $first = $this->runCommand();
        $second = $this->runCommand();

        self::assertSame(Command::SUCCESS, $first->getStatusCode());
        self::assertStringStartsWith('Embedded 1 records in 1 chunks, 0 unchanged', $first->getDisplay());
        self::assertSame(Command::SUCCESS, $second->getStatusCode());
        self::assertStringStartsWith('Embedded 0 records in 0 chunks, 1 unchanged', $second->getDisplay());
        self::assertCount(1, $this->aimProvider->requests);
        self::assertSame([0.1, 0.2, 0.3], array_map(static fn (float $value): float => round($value, 6), $this->storedChunks($uid)[0]['vector']));
    }

    #[Test]
    public function failsAndNamesTheRecordsTheProviderRefused(): void
    {
        $uid = $this->createIndexRecord('Library', 'The library lends books and games.');
        $this->aimProvider->failing = true;

        $tester = $this->runCommand();

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Index record ' . $uid . ': AiM returned no embeddings', $tester->getDisplay());
    }

    private function runCommand(): CommandTester
    {
        $tester = new CommandTester($this->get(SynchroniseEmbeddingsCommand::class));
        $tester->execute([]);

        return $tester;
    }
}
