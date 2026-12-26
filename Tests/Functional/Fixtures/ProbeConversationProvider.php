<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use B13\Aim\Attribute\AsAiProvider;
use B13\Aim\Capability\ConversationCapableInterface;
use B13\Aim\Provider\AiProviderInterface;
use B13\Aim\Request\ConversationRequest;
use B13\Aim\Response\ConversationResponse;

/**
 * Like ProbeEmbeddingProvider, for conversations in frontend sub-requests.
 */
#[AsAiProvider(identifier: 'probe-chat', name: 'probe-chat')]
final class ProbeConversationProvider implements AiProviderInterface, ConversationCapableInterface
{
    public static ?RecordingConversationProvider $recorder = null;

    public function processConversationRequest(ConversationRequest $request): ConversationResponse
    {
        if (!self::$recorder instanceof RecordingConversationProvider) {
            throw new \LogicException('The test has to set a recorder.', 1798280001);
        }

        return self::$recorder->processConversationRequest($request);
    }
}
