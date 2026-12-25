<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use B13\Aim\Attribute\AsAiProvider;
use B13\Aim\Capability\EmbeddingCapableInterface;
use B13\Aim\Provider\AiProviderInterface;
use B13\Aim\Request\EmbeddingRequest;
use B13\Aim\Response\EmbeddingResponse;

/**
 * Frontend sub-requests boot a new container, which drops providers added to the
 * registry at runtime. This one is registered by the container itself and passes
 * requests on to the recorder of the test.
 */
#[AsAiProvider(identifier: 'probe', name: 'probe')]
final class ProbeEmbeddingProvider implements AiProviderInterface, EmbeddingCapableInterface
{
    public static ?RecordingEmbeddingProvider $recorder = null;

    public function processEmbeddingRequest(EmbeddingRequest $request): EmbeddingResponse
    {
        if (!self::$recorder instanceof RecordingEmbeddingProvider) {
            throw new \LogicException('The test has to set a recorder.', 1798209001);
        }

        return self::$recorder->processEmbeddingRequest($request);
    }
}
