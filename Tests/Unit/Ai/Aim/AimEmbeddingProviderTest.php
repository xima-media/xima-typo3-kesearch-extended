<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai\Aim;

use B13\Aim\Response\AiUsageStatistics;
use B13\Aim\Response\EmbeddingResponse;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimClientInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;

#[RequiresMethod(EmbeddingResponse::class, 'isSuccessful')]
final class AimEmbeddingProviderTest extends UnitTestCase
{
    /** @var list<array{texts: list<string>, dimensions: int, model: string, provider: string}> */
    private array $calls = [];

    #[Test]
    public function sendsAllTextsInOneCallWithTheConfiguration(): void
    {
        $embeddings = $this->provider($this->response([[0.1, 0.2, 0.3], [0.4, 0.5, 0.6]]))
            ->embedBatch(['first text', 'second text']);

        self::assertSame(
            [['texts' => ['first text', 'second text'], 'dimensions' => 3, 'model' => 'demo-model', 'provider' => 'demo']],
            $this->calls,
        );
        self::assertSame([0.4, 0.5, 0.6], $embeddings[1]->vector);
        self::assertSame('demo-model', $embeddings[1]->model);
    }

    #[Test]
    public function anEmptyBatchMakesNoCall(): void
    {
        self::assertSame([], $this->provider($this->response([]))->embedBatch([]));
        self::assertSame([], $this->calls);
    }

    #[Test]
    public function aResponseWithoutModelCountsAsTheConfiguredModel(): void
    {
        self::assertSame('demo-model', $this->provider($this->response([[0.1, 0.2, 0.3]]))->embed('text')->model);
    }

    #[Test]
    public function rejectsAnotherModel(): void
    {
        $this->expectFailure(1798190008);

        $this->provider($this->response([[0.1, 0.2, 0.3]], 'other-model'))->embed('text');
    }

    #[Test]
    public function rejectsAnotherNumberOfDimensions(): void
    {
        $this->expectFailure(1798190005);

        $this->provider($this->response([[0.1, 0.2]]))->embed('text');
    }

    #[Test]
    public function rejectsAnotherNumberOfEmbeddings(): void
    {
        $this->expectFailure(1798190004);

        $this->provider($this->response([[0.1, 0.2, 0.3]]))->embedBatch(['first text', 'second text']);
    }

    #[Test]
    public function rejectsAnEmptyText(): void
    {
        $this->expectFailure(1798190003);

        $this->provider($this->response([[0.1, 0.2, 0.3]]))->embedBatch(['text', ' ']);
    }

    #[Test]
    public function reportsTheErrorsOfAnUnsuccessfulResponse(): void
    {
        $this->expectException(EmbeddingFailedException::class);
        $this->expectExceptionCode(1798190007);
        $this->expectExceptionMessage('model not found');

        $this->provider(new EmbeddingResponse(errors: ['model not found']))->embed('text');
    }

    #[Test]
    public function wrapsFailuresOfAim(): void
    {
        $this->expectException(EmbeddingFailedException::class);
        $this->expectExceptionCode(1798190006);
        $this->expectExceptionMessage('connection refused');

        $this->provider(new \RuntimeException('connection refused'))->embed('text');
    }

    private function expectFailure(int $code): void
    {
        $this->expectException(EmbeddingFailedException::class);
        $this->expectExceptionCode($code);
    }

    /**
     * @param list<list<float>> $embeddings
     */
    private function response(array $embeddings, string $modelUsed = ''): EmbeddingResponse
    {
        return new EmbeddingResponse($embeddings, new AiUsageStatistics(modelUsed: $modelUsed));
    }

    private function provider(EmbeddingResponse|\Throwable $result): AimEmbeddingProvider
    {
        $client = new class($result, $this->calls) implements AimClientInterface {
            /**
             * @param list<array{texts: list<string>, dimensions: int, model: string, provider: string}> $calls
             */
            public function __construct(
                private readonly EmbeddingResponse|\Throwable $result,
                private array &$calls,
            ) {
            }

            public function embed(array $texts, int $dimensions, string $model, string $provider): EmbeddingResponse
            {
                $this->calls[] = ['texts' => $texts, 'dimensions' => $dimensions, 'model' => $model, 'provider' => $provider];
                if ($this->result instanceof \Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        };

        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturnCallback(
            static fn (string $extension, string $path): mixed => ['embeddingModel' => 'demo-model', 'embeddingDimensions' => 3, 'aimProvider' => 'demo'][$path],
        );

        return new AimEmbeddingProvider($client, new EmbeddingConfiguration($extensionConfiguration));
    }
}
