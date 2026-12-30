<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

/**
 * Takes the place of the AiM provider when b13/aim is not installed or not loaded, so
 * services that depend on embeddings can still be built and fail only when they are used.
 *
 * @internal
 */
final readonly class UnavailableEmbeddingProvider implements EmbeddingProviderInterface
{
    public function __construct(
        private EmbeddingConfiguration $configuration,
    ) {
    }

    public function embed(string $text): Embedding
    {
        throw self::unavailable();
    }

    public function embedBatch(array $texts): array
    {
        throw self::unavailable();
    }

    public function model(): string
    {
        return $this->configuration->model();
    }

    public function dimensions(): int
    {
        return $this->configuration->dimensions();
    }

    public static function unavailable(): EmbeddingFailedException
    {
        return new EmbeddingFailedException(
            'Embeddings need the extension b13/aim. Install it with "composer require b13/aim" and configure an AiM provider that offers embeddings.',
            1798190001,
        );
    }
}
