<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;

/**
 * Embeds what visitors search for. It never fails: without an embedding the caller keeps
 * the keyword search, which is what visitors get at a limit, without AiM or when the
 * provider is down. Search words can be personal data, so they reach no log: AiM records
 * these requests without their text, and failures are logged by code only, because
 * provider messages may quote the input.
 *
 * @internal
 */
final class VisitorQueryEmbedder
{
    /**
     * @var array<string, bool>
     */
    private array $hasStoredEmbeddings = [];

    public function __construct(
        private readonly EmbeddingProviderInterface $visitorEmbeddingProvider,
        private readonly VisitorRequestLimiter $limiter,
        private readonly EmbeddingRepository $embeddingRepository,
        private readonly LoggerInterface $logger,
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

    /**
     * Whether the semantic query can find results in this scope, so a visitor query is
     * only embedded while there is something it could match.
     *
     * @param string $where a WHERE of tx_kesearch_index, as SemanticSearch::nearest() takes it
     */
    public function hasStoredEmbeddings(string $where): bool
    {
        $model = $this->visitorEmbeddingProvider->model();
        $key = hash('sha256', $model . "\0" . $where);

        return $this->hasStoredEmbeddings[$key] ??= $this->findStoredEmbeddings($model, $where);
    }

    private function findStoredEmbeddings(string $model, string $where): bool
    {
        try {
            return $this->embeddingRepository->hasEmbeddings($model, $where);
        } catch (InvalidFieldNameException) {
            // The vector column exists only once the first indexing run has added it.
            return false;
        } catch (DbalException $exception) {
            $this->logger->warning(
                'Stored embeddings could not be checked, the keyword search answers alone. Error code {code}.',
                ['code' => $exception->getCode()],
            );

            return false;
        }
    }
}
