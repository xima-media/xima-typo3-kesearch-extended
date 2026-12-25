<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use B13\Aim\Capability\EmbeddingCapableInterface;
use B13\Aim\Domain\Model\AiProviderManifest;
use B13\Aim\Provider\AiProviderInterface;
use B13\Aim\Request\EmbeddingRequest;
use B13\Aim\Response\EmbeddingResponse;
use Psr\Container\ContainerInterface;

final class RecordingEmbeddingProvider implements AiProviderInterface, EmbeddingCapableInterface
{
    /** @var list<EmbeddingRequest> */
    public array $requests = [];

    /**
     * Fails like providers that quote the refused input in their error.
     */
    public bool $failing = false;

    /**
     * Throws like HTTP clients that quote the response body, which can repeat the input.
     */
    public bool $throwing = false;

    /**
     * @var list<float>
     */
    public array $vector = [0.1, 0.2, 0.3];

    public function processEmbeddingRequest(EmbeddingRequest $request): EmbeddingResponse
    {
        $this->requests[] = $request;
        if ($this->throwing) {
            throw new \RuntimeException(sprintf('Server answered: cannot embed "%s".', implode('", "', $request->input)), 1798197001);
        }
        if ($this->failing) {
            return new EmbeddingResponse(errors: [sprintf('Cannot embed "%s".', implode('", "', $request->input))]);
        }

        return new EmbeddingResponse(array_fill(0, count($request->input), $this->vector));
    }

    public function manifest(string $identifier): AiProviderManifest
    {
        $container = new class($this) implements ContainerInterface {
            public function __construct(
                private readonly RecordingEmbeddingProvider $provider,
            ) {
            }

            public function get(string $id): RecordingEmbeddingProvider
            {
                return $this->provider;
            }

            public function has(string $id): bool
            {
                return true;
            }
        };

        return new AiProviderManifest(
            identifier: $identifier,
            name: $identifier,
            description: '',
            iconIdentifier: '',
            supportedModels: [],
            capabilities: [EmbeddingCapableInterface::class],
            serviceName: 'test.' . $identifier,
            container: $container,
        );
    }
}
