<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Embeds what visitors search for. It never fails: without an embedding the caller keeps
 * the keyword search, which is what visitors get at a limit, without AiM or when the
 * provider is down. Search words can be personal data, so they reach no log: AiM records
 * these requests without their text, and failures are logged by code only, because
 * provider messages may quote the input.
 */
final readonly class VisitorQueryEmbedder
{
    public function __construct(
        private EmbeddingProviderInterface $visitorEmbeddingProvider,
        private VisitorRequestLimiter $limiter,
        private LoggerInterface $logger,
    ) {
    }

    public function embed(string $searchWord, ServerRequestInterface $request): ?Embedding
    {
        if (!$this->limiter->accept($request)) {
            return null;
        }

        try {
            return $this->visitorEmbeddingProvider->embed($searchWord);
        } catch (EmbeddingFailedException $exception) {
            $this->logger->warning(
                'A search word could not be embedded, the keyword search answers alone. Error code {code}.',
                ['code' => $exception->getCode()],
            );

            return null;
        }
    }
}
