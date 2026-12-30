<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Hybrid;

use Doctrine\DBAL\Exception as DbalException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\FreshnessModifier;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingFactorModifier;

/**
 * Finds the records nearest to a search among the rows that pass ke_search's own
 * WHERE, so starting points, language, facets, user groups and start and end time
 * apply exactly like in the keyword search. MariaDB's vector index cannot be combined
 * with such a WHERE, so all permitted chunks are compared. The search vector comes
 * from a derived table, because MariaDB parses VEC_FromText() in the distance
 * expression again for every chunk.
 *
 * @internal
 */
final readonly class SemanticSearch
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private RankingFactorModifier $rankingFactorModifier,
        private FreshnessModifier $freshnessModifier,
    ) {
    }

    /**
     * @param string $where a WHERE of tx_kesearch_index without the keyword condition
     * @param float $maxDistance cosine distance a chunk may have at most, 0 for any
     * @return list<int> index uids, most similar first
     * @throws DbalException for example without vector column
     */
    public function nearest(Embedding $search, string $where, int $limit, float $maxDistance): array
    {
        $distance = sprintf('VEC_DISTANCE_COSINE(e.%s, search.embedding)', EmbeddingSchema::VECTOR_COLUMN);
        $similarity = $this->withFreshness($this->rankingFactorModifier->modifyScore('1 - ' . $distance, ''));
        $parameters = ['vector' => $search->toVectorText(), 'model' => $search->model];
        $cutoff = '';
        if ($maxDistance > 0) {
            $cutoff = ' AND ' . $distance . ' <= :maxDistance';
            $parameters['maxDistance'] = $maxDistance;
        }

        $sql = sprintf(
            'SELECT e.index_uid FROM (SELECT VEC_FromText(:vector) AS embedding) search'
            . ' INNER JOIN %1$s e INNER JOIN %2$s ON %2$s.uid = e.index_uid'
            . ' WHERE e.model = :model AND (%3$s)%4$s'
            . ' GROUP BY e.index_uid ORDER BY MAX(%5$s) DESC, e.index_uid LIMIT %6$d',
            EmbeddingSchema::TABLE,
            EmbeddingRepository::INDEX_TABLE,
            $where,
            $cutoff,
            $similarity,
            $limit,
        );

        return array_map(
            intval(...),
            $this->connectionPool->getConnectionForTable(EmbeddingSchema::TABLE)
                ->executeQuery($sql, $parameters, ['maxDistance' => Connection::PARAM_STR])
                ->fetchFirstColumn(),
        );
    }

    /**
     * The similarity of distant records is negative, and a factor below 1 would
     * bring it closer to zero and move older records up.
     */
    private function withFreshness(string $similarity): string
    {
        $weighted = $this->freshnessModifier->modifyScore($similarity, '');

        return $weighted === $similarity ? $similarity : sprintf('LEAST(%s, %s)', $similarity, $weighted);
    }
}
