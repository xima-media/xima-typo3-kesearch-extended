<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Aim;

use B13\Aim\Ai;
use B13\Aim\Response\EmbeddingResponse;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;

final readonly class AimClient implements AimClientInterface
{
    public function __construct(
        private Ai $ai,
    ) {
    }

    public function embed(array $texts, int $dimensions, string $model, string $provider): EmbeddingResponse
    {
        $response = $this->ai->embed(
            input: $texts,
            dimensions: $dimensions,
            model: $model,
            extensionKey: EmbeddingConfiguration::EXTENSION_KEY,
            provider: $provider,
        );

        if (!$response instanceof EmbeddingResponse) {
            throw new EmbeddingFailedException(
                sprintf('AiM returned %s instead of an embedding response.', get_debug_type($response)),
                1798190002,
            );
        }

        return $response;
    }
}
