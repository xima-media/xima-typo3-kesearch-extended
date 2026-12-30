<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use B13\Aim\Capability\ConversationCapableInterface;
use B13\Aim\Domain\Model\AiProviderManifest;
use B13\Aim\Provider\AiProviderInterface;
use B13\Aim\Request\ConversationRequest;
use B13\Aim\Response\ConversationResponse;
use B13\Aim\Response\StreamChunkIterator;
use Psr\Container\ContainerInterface;

final class RecordingConversationProvider implements AiProviderInterface, ConversationCapableInterface
{
    /** @var list<ConversationRequest> */
    public array $requests = [];

    /**
     * @var list<string>
     */
    public array $chunks = ['Open ', 'daily ', '[1].'];

    public bool $streaming = true;

    /**
     * Fails like providers that quote the refused input in their error.
     */
    public bool $failing = false;

    /**
     * Breaks off like HTTP clients that quote the response body, which can repeat the input.
     */
    public bool $breakingOff = false;

    /**
     * Throws like HTTP clients that quote the response body, which can repeat the input.
     */
    public bool $throwing = false;

    /**
     * Runs during each request, like changes of others while the provider answers.
     */
    public ?\Closure $whileAnswering = null;

    public function processConversationRequest(ConversationRequest $request): ConversationResponse
    {
        $this->requests[] = $request;
        ($this->whileAnswering ?? static fn () => null)();
        $input = $request->systemPrompt . (string)json_encode($request->messages);
        if ($this->throwing) {
            throw new \RuntimeException(sprintf('Server answered: cannot answer "%s".', $input), 1798230102);
        }
        if ($this->failing) {
            return new ConversationResponse('', errors: [sprintf('Cannot answer "%s".', $input)]);
        }
        if (!$this->streaming) {
            return new ConversationResponse(implode('', $this->chunks));
        }

        $chunks = $this->chunks;
        $breakingOff = $this->breakingOff;
        $generator = (static function () use ($chunks, $breakingOff, $input): \Generator {
            yield from $chunks;
            if ($breakingOff) {
                throw new \RuntimeException(sprintf('Stream closed while answering "%s".', $input), 1798230101);
            }
        })();

        return new ConversationResponse('', streamIterator: new StreamChunkIterator($generator, $request->configuration));
    }

    public function manifest(string $identifier): AiProviderManifest
    {
        $container = new class($this) implements ContainerInterface {
            public function __construct(
                private readonly RecordingConversationProvider $provider,
            ) {
            }

            public function get(string $id): RecordingConversationProvider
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
            capabilities: [ConversationCapableInterface::class],
            serviceName: 'test.' . $identifier,
            container: $container,
        );
    }
}
