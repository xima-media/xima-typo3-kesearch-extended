<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Aim;

use B13\Aim\Response\EmbeddingResponse;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;

/**
 * AiM reports two failures as success: a different model when its auto model switch
 * fires, and vectors of another length. Both would corrupt the index silently, so both
 * are rejected here.
 *
 * @internal
 */
final readonly class AimEmbeddingProvider implements EmbeddingProviderInterface
{
    public function __construct(
        private AimClientInterface $client,
        private EmbeddingConfiguration $configuration,
    ) {
    }

    public function embed(string $text): Embedding
    {
        return $this->embedBatch([$text])[0];
    }

    public function embedBatch(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        foreach ($texts as $index => $text) {
            if (trim($text) === '') {
                throw new EmbeddingFailedException(sprintf('Text %d is empty.', $index), 1798190003);
            }
        }

        $response = $this->request($texts);
        $model = $this->usedModel($response);

        if (count($response->embeddings) !== count($texts)) {
            throw new EmbeddingFailedException(
                sprintf('Expected %d embeddings, AiM returned %d.', count($texts), count($response->embeddings)),
                1798190004,
            );
        }

        $embeddings = [];
        foreach ($response->embeddings as $index => $vector) {
            if (count($vector) !== $this->dimensions()) {
                throw new EmbeddingFailedException(
                    sprintf(
                        'Model "%s" returned %d dimensions for text %d, %d are configured.',
                        $model,
                        count($vector),
                        $index,
                        $this->dimensions(),
                    ),
                    1798190005,
                );
            }
            $embeddings[] = new Embedding($vector, $model);
        }

        return $embeddings;
    }

    public function model(): string
    {
        return $this->configuration->model();
    }

    public function dimensions(): int
    {
        return $this->configuration->dimensions();
    }

    /**
     * @param list<string> $texts
     */
    private function request(array $texts): EmbeddingResponse
    {
        try {
            $response = $this->client->embed($texts, $this->dimensions(), $this->model(), $this->configuration->provider());
        } catch (EmbeddingFailedException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new EmbeddingFailedException('AiM failed: ' . $exception->getMessage(), 1798190006, $exception);
        }

        if (!$response->isSuccessful()) {
            $errors = array_map(
                static fn (mixed $error): string => is_scalar($error) ? (string)$error : get_debug_type($error),
                $response->errors,
            );
            throw new EmbeddingFailedException(
                'AiM returned no embeddings: ' . ($errors === [] ? 'empty response' : implode('; ', $errors)),
                1798190007,
            );
        }

        return $response;
    }

    /**
     * Some providers, Ollama among them, report no model; that counts as the configured one.
     */
    private function usedModel(EmbeddingResponse $response): string
    {
        $reported = trim($response->usage->modelUsed);
        if ($reported === '' || $reported === $this->model()) {
            return $this->model();
        }

        throw new EmbeddingFailedException(
            sprintf(
                'AiM used the model "%s" instead of "%s". Set the AiM provider in the extension configuration.',
                $reported,
                $this->model(),
            ),
            1798190008,
        );
    }
}
