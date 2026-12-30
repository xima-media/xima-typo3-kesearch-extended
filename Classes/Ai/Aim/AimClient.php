<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Aim;

use B13\Aim\Capability\EmbeddingCapableInterface;
use B13\Aim\Governance\PrivacyLevel;
use B13\Aim\Middleware\AiMiddlewarePipeline;
use B13\Aim\Provider\ProviderResolver;
use B13\Aim\Provider\ResolvedProvider;
use B13\Aim\Request\EmbeddingRequest;
use B13\Aim\Response\EmbeddingResponse;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;

/**
 * AiM's facade sends a request to its default provider when the requested one is
 * unavailable. A chosen provider is therefore resolved here and asked alone, so texts
 * never reach a provider nobody chose.
 *
 * @internal
 */
final readonly class AimClient implements AimClientInterface
{
    /**
     * @param PrivacyLevel|null $privacyLevel only raises the level of the AiM configuration, never lowers it
     * @param bool $fallbackAllowed AiM logs the errors of fallback providers, which can quote the input
     */
    public function __construct(
        private ProviderResolver $providerResolver,
        private AiMiddlewarePipeline $pipeline,
        private ?PrivacyLevel $privacyLevel = null,
        private bool $fallbackAllowed = true,
    ) {
    }

    public function embed(array $texts, int $dimensions, string $model, string $provider): EmbeddingResponse
    {
        $resolvedProvider = $this->resolve($provider, $model);
        $request = new EmbeddingRequest(
            configuration: $resolvedProvider->configuration,
            input: $texts,
            model: $model,
            dimensions: $dimensions,
            metadata: ['extension' => EmbeddingConfiguration::EXTENSION_KEY],
            privacyLevelOverride: $this->privacyLevel,
        );

        $response = $provider === '' && $this->fallbackAllowed
            ? $this->pipeline->dispatchWithFallback(
                $request,
                $this->providerResolver->buildFallbackChain(EmbeddingCapableInterface::class, $resolvedProvider),
            )
            : $this->pipeline->dispatch($request, $resolvedProvider);

        if (!$response instanceof EmbeddingResponse) {
            throw new EmbeddingFailedException(
                sprintf('AiM returned %s instead of an embedding response.', get_debug_type($response)),
                1798190002,
            );
        }

        return $response;
    }

    private function resolve(string $provider, string $model): ResolvedProvider
    {
        if ($provider === '') {
            return $this->providerResolver->resolveForCapability(EmbeddingCapableInterface::class);
        }

        return $this->providerResolver->resolveByString($provider . ':' . $model, EmbeddingCapableInterface::class);
    }
}
