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
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGeneratorInterface;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;

/**
 * Questions of visitors go to the provider chosen in `answerProvider` only: there is
 * no default, AiM may not reroute them, and there is no fallback chain. AiM logs them
 * without content and adds no system prompt of its own. Exceptions carry no previous
 * exception, because provider messages may quote the prompt.
 *
 * @internal
 */
final readonly class AimAnswerGenerator implements AnswerGeneratorInterface
{
    public function __construct(
        private ProviderResolver $providerResolver,
        private AiMiddlewarePipeline $pipeline,
        private ExtensionConfiguration $extensionConfiguration,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->provider() !== '';
    }

    public function generate(string $instruction, string $question, array $sources): iterable
    {
        $prompt = AnswerPrompt::create($instruction, $question, $sources);
        $provider = $this->resolve();
        try {
            $response = $this->pipeline->dispatch(
                new ConversationRequest(
                    configuration: $provider->configuration,
                    messages: [new UserMessage($prompt->userPrompt)],
                    systemPrompt: $prompt->systemPrompt,
                    disableAutomaticSystemPrompt: true,
                    metadata: ['extension' => EmbeddingConfiguration::EXTENSION_KEY],
                    stream: true,
                    privacyLevelOverride: PrivacyLevel::Reduced,
                ),
                $provider,
            );
        } catch (\Throwable $exception) {
            throw new AnswerFailedException(
                sprintf('The AI provider failed with %s %s.', $exception::class, $exception->getCode()),
                1798230007,
            );
        }
        if (!$response instanceof ConversationResponse || !$response->isSuccessful()) {
            throw new AnswerFailedException('The AI provider returned no answer.', 1798230003);
        }
        $stream = $response->streamIterator;
        if (!$stream instanceof \Traversable) {
            yield $response->content;
            return;
        }

        try {
            foreach ($stream as $chunk) {
                yield (string)$chunk;
            }
        } catch (\Throwable $exception) {
            throw new AnswerFailedException(
                sprintf('The answer stream broke off with %s %s.', $exception::class, $exception->getCode()),
                1798230004,
            );
        }
    }

    private function resolve(): ResolvedProvider
    {
        $provider = $this->provider();
        if ($provider === '') {
            throw new AnswerFailedException('No AiM provider is chosen for answers.', 1798230005);
        }

        try {
            $resolved = $this->providerResolver->resolveByString($provider, ConversationCapableInterface::class);
        } catch (\Throwable $exception) {
            throw new AnswerFailedException(
                sprintf('The AiM provider for answers cannot be used: %s %s.', $exception::class, $exception->getCode()),
                1798230006,
            );
        }

        return new ResolvedProvider(
            $resolved->manifest,
            new ProviderConfiguration([...$resolved->configuration->row, 'rerouting_allowed' => 0]),
        );
    }

    private function provider(): string
    {
        try {
            $provider = $this->extensionConfiguration->get(EmbeddingConfiguration::EXTENSION_KEY, 'answerProvider');
        } catch (ExtensionConfigurationExtensionNotConfiguredException|ExtensionConfigurationPathDoesNotExistException) {
            return '';
        }

        return is_string($provider) ? trim($provider) : '';
    }
}
