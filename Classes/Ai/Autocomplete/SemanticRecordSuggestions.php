<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Autocomplete;

use Doctrine\DBAL\Exception as DbalException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\Hybrid\SemanticSearch;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorQueryEmbedder;
use Xima\XimaTypo3KesearchExtended\Autocomplete\RecordSuggestion;
use Xima\XimaTypo3KesearchExtended\Autocomplete\RecordSuggestionFinder;

/**
 * Fills the record suggestions the title matches leave free with the records nearest
 * in meaning to the input. Only these slots cost a provider request, and whenever the
 * input cannot be embedded or compared, the title matches answer alone.
 *
 * @internal
 */
final readonly class SemanticRecordSuggestions
{
    public function __construct(
        private VisitorQueryEmbedder $visitorQueryEmbedder,
        private SemanticSearch $semanticSearch,
        private EmbeddingConfiguration $embeddingConfiguration,
        private RecordSuggestionFinder $recordSuggestionFinder,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<RecordSuggestion> $suggestions
     * @param list<int> $startingPoints
     * @return list<RecordSuggestion>
     */
    public function addTo(array $suggestions, string $term, array $startingPoints, int $languageId, int $limit, ServerRequestInterface $request): array
    {
        if (count($suggestions) >= $limit) {
            return $suggestions;
        }
        $scopeCondition = $this->recordSuggestionFinder->visibilityCondition($startingPoints, $languageId);
        if (!$this->visitorQueryEmbedder->hasStoredEmbeddings($scopeCondition)) {
            return $suggestions;
        }
        $embedding = $this->visitorQueryEmbedder->embed($term, $request);
        if (!$embedding instanceof Embedding) {
            return $suggestions;
        }

        try {
            // As many as the limit, so the free slots stay filled even if every title match is among them.
            $nearest = $this->semanticSearch->nearest(
                $embedding,
                $scopeCondition,
                $limit,
                $this->embeddingConfiguration->semanticMaxDistance(),
            );
        } catch (DbalException $exception) {
            // The message of a failed query contains the query and with it the input.
            $this->logger->warning(
                'The nearest records could not be found, the autocomplete suggests title matches only. Error code {code}.',
                ['code' => $exception->getCode()],
            );

            return $suggestions;
        }

        return $this->recordSuggestionFinder->addRecords($suggestions, $nearest, $startingPoints, $languageId, $limit, $request);
    }
}
