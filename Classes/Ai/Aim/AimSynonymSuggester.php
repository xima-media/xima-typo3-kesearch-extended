<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Aim;

use B13\Aim\Capability\ConversationCapableInterface;
use B13\Aim\Domain\Model\ProviderConfiguration;
use B13\Aim\Governance\PrivacyLevel;
use B13\Aim\Middleware\AiMiddlewarePipeline;
use B13\Aim\Provider\ProviderResolver;
use B13\Aim\Provider\ResolvedProvider;
use B13\Aim\Request\ConversationRequest;
use B13\Aim\Request\Message\UserMessage;
use B13\Aim\Response\ConversationResponse;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymPrompt;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggesterInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggestion;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggestionFailedException;

/**
 * Search phrases can contain personal data: they go to the provider chosen in
 * `synonymProvider` only, without a default, rerouting or fallback chain, and AiM
 * logs them without content. The request runs through the
 * pipeline of AiM, so its budgets apply.
 *
 * @internal
 */
final readonly class AimSynonymSuggester implements SynonymSuggesterInterface
{
    public function __construct(
        private ProviderResolver $providerResolver,
        private AiMiddlewarePipeline $pipeline,
        private ExtensionConfiguration $extensionConfiguration,
    ) {
    }

    public function findUnavailabilityReason(): ?string
    {
        return $this->provider() === ''
            ? 'No AiM provider is chosen for synonym proposals, set "synonymProvider" in the extension configuration.'
            : null;
    }

    public function suggest(string $phrase, string $languageCode): SynonymSuggestion
    {
        try {
            $provider = $this->resolve();
            $response = $this->pipeline->dispatch(
                new ConversationRequest(
                    configuration: $provider->configuration,
                    messages: [new UserMessage($phrase)],
                    systemPrompt: SynonymPrompt::instruction($languageCode),
                    disableAutomaticSystemPrompt: true,
                    metadata: ['extension' => EmbeddingConfiguration::EXTENSION_KEY],
                    privacyLevelOverride: PrivacyLevel::Reduced,
                ),
                $provider,
            );
        } catch (\Throwable $exception) {
            // Without message and previous exception: provider errors can quote the phrase.
            throw new SynonymSuggestionFailedException(
                sprintf('The AI provider failed with %s %s.', $exception::class, $exception->getCode()),
                1798380003,
            );
        }
        if (!$response instanceof ConversationResponse || !$response->isSuccessful()) {
            throw new SynonymSuggestionFailedException(
                'The AI provider returned no answer. Check the AiM configuration, its budget and the request log.',
                1798380004,
            );
        }

        return new SynonymSuggestion(
            SynonymPrompt::readReply($response->content, $phrase),
            $response->usage->modelUsed !== '' ? $response->usage->modelUsed : $provider->configuration->model,
        );
    }

    private function resolve(): ResolvedProvider
    {
        $resolved = $this->providerResolver->resolveByString($this->provider(), ConversationCapableInterface::class);

        return new ResolvedProvider(
            $resolved->manifest,
            new ProviderConfiguration([...$resolved->configuration->row, 'rerouting_allowed' => 0]),
        );
    }

    private function provider(): string
    {
        try {
            $provider = $this->extensionConfiguration->get(EmbeddingConfiguration::EXTENSION_KEY, 'synonymProvider');
        } catch (ExtensionConfigurationExtensionNotConfiguredException|ExtensionConfigurationPathDoesNotExistException) {
            return '';
        }

        return is_string($provider) ? trim($provider) : '';
    }
}
