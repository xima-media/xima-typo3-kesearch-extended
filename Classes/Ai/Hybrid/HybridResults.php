<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Hybrid;

use Doctrine\DBAL\Exception as DbalException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Lib\Db;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorQueryEmbedder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

/**
 * Adds the records nearest to the search word to the keyword hits of ke_search.
 *
 * The keyword condition in the WHERE becomes "keyword condition OR uid IN (nearest
 * records)", so every keyword hit stays, and the result count and the facets, which
 * reuse FROM and WHERE, cover both lists. With relevance sorting both lists are
 * merged by rank; any other sorting stays as the visitor chose it.
 *
 * Whenever something is missing, the query stays the keyword search.
 */
final class HybridResults
{
    private const KEYWORD_CANDIDATES = 200;
    private const RANK_ALIAS = 'tx_ximatypo3kesearchextended_hybrid_rank';
    private const TABLE = EmbeddingRepository::INDEX_TABLE;

    /**
     * ke_search builds the query again for the facets, and a search word must neither
     * reach the provider twice nor count against the visitor's limit twice.
     *
     * @var array<string, ?Embedding>
     */
    private array $embeddingBySearchWord = [];

    /**
     * @var array<string, list<int>>
     */
    private array $nearestBySearch = [];

    /**
     * @var array<string, list<int>>
     */
    private array $rankingBySearch = [];

    private bool $hasLoggedUnknownQuery = false;

    public function __construct(
        private readonly FeatureSettings $featureSettings,
        private readonly EmbeddingConfiguration $embeddingConfiguration,
        private readonly VisitorQueryEmbedder $visitorQueryEmbedder,
        private readonly SemanticSearch $semanticSearch,
        private readonly ConnectionPool $connectionPool,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParts
     * @param string $scoreExpression the score of ke_search, which starts with the match of its search columns
     * @param string $rankingScoreExpression the score the results are sorted by
     * @return array<string, mixed>
     */
    public function addTo(array $queryParts, Db $db, string $scoreExpression, string $rankingScoreExpression): array
    {
        $request = $db->searchContext->getRequest() ?? $GLOBALS['TYPO3_REQUEST'] ?? null;
        $wordsAgainst = $db->searchContext->getWordsAgainst();
        if (!$this->featureSettings->isHybridEnabled() || $wordsAgainst === '' || !$request instanceof ServerRequestInterface) {
            return $queryParts;
        }

        $where = (string)($queryParts['WHERE'] ?? '');
        $matchColumns = preg_match('/^MATCH \(([^()]+)\) AGAINST \(/', $scoreExpression, $matches) === 1 ? $matches[1] : '';
        $keywordMatch = sprintf(
            'MATCH (%s) AGAINST (%s IN BOOLEAN MODE)',
            $matchColumns,
            $this->connectionPool->getConnectionForTable(self::TABLE)->quote($wordsAgainst),
        );
        $keywordCondition = ' AND ' . $keywordMatch . ' ';
        $position = strpos($where, $keywordCondition);
        if ($matchColumns === '' || $position === false) {
            $this->logUnknownQuery();

            return $queryParts;
        }

        $searchKey = hash('sha256', $db->searchContext->getSword() . "\0" . $where . "\0" . $rankingScoreExpression);
        $nearest = $this->nearestBySearch[$searchKey] ??= $this->findNearest(
            $db->searchContext->getSword(),
            $request,
            substr_replace($where, ' ', $position, strlen($keywordCondition)),
        );
        if ($nearest === []) {
            return $queryParts;
        }

        $queryParts['WHERE'] = substr_replace(
            $where,
            sprintf(' AND (%s OR %s.uid IN (%s)) ', $keywordMatch, self::TABLE, implode(',', $nearest)),
            $position,
            strlen($keywordCondition),
        );

        if (!$this->isSortedByRelevance((string)($queryParts['ORDERBY'] ?? ''))) {
            return $queryParts;
        }

        $ranking = $this->rankingBySearch[$searchKey] ??= ReciprocalRankFusion::fuse(
            $this->keywordRanking($queryParts, $where, $rankingScoreExpression),
            $nearest,
        );
        // FIELD() is 0 for records outside the ranking, so they follow, sorted by score.
        $queryParts['SELECT'] .= sprintf(', FIELD(%s.uid, %s) AS %s', self::TABLE, implode(',', array_reverse($ranking)), self::RANK_ALIAS);
        $queryParts['ORDERBY'] = self::RANK_ALIAS . ' desc, ' . $queryParts['ORDERBY'];

        return $queryParts;
    }

    /**
     * @return list<int>
     */
    private function findNearest(string $searchWord, ServerRequestInterface $request, string $whereWithoutKeywords): array
    {
        if (!array_key_exists($searchWord, $this->embeddingBySearchWord)) {
            $this->embeddingBySearchWord[$searchWord] = $this->visitorQueryEmbedder->embed($searchWord, $request);
        }
        $embedding = $this->embeddingBySearchWord[$searchWord];
        if (!$embedding instanceof Embedding) {
            return [];
        }

        try {
            return $this->semanticSearch->nearest(
                $embedding,
                $whereWithoutKeywords,
                $this->featureSettings->getHybridSemanticResults(),
                $this->embeddingConfiguration->semanticMaxDistance(),
            );
        } catch (DbalException $exception) {
            // The message of a failed query contains the query and with it the search word.
            $this->logger->warning(
                'The nearest records could not be found, the keyword search answers alone. Error code {code}.',
                ['code' => $exception->getCode()],
            );

            return [];
        }
    }

    /**
     * @param array<string, mixed> $queryParts
     * @return list<int>
     */
    private function keywordRanking(array $queryParts, string $where, string $rankingScoreExpression): array
    {
        $sql = sprintf(
            'SELECT %1$s.uid FROM %2$s WHERE %3$s ORDER BY %4$s DESC, %1$s.uid LIMIT %5$d',
            self::TABLE,
            $queryParts['FROM'] ?? self::TABLE,
            $where,
            $rankingScoreExpression,
            self::KEYWORD_CANDIDATES,
        );

        return array_map(intval(...), $this->connectionPool->getConnectionForTable(self::TABLE)->executeQuery($sql)->fetchFirstColumn());
    }

    private function isSortedByRelevance(string $orderBy): bool
    {
        $firstField = explode(' ', trim(explode(',', $orderBy)[0]))[0];

        return strtolower($firstField) === 'score';
    }

    private function logUnknownQuery(): void
    {
        if ($this->hasLoggedUnknownQuery) {
            return;
        }
        $this->hasLoggedUnknownQuery = true;
        $this->logger->warning('The ke_search query has no known keyword condition, the search stays without semantic results.');
    }
}
