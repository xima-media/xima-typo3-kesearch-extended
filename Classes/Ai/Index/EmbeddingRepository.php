<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Index;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;

/**
 * Doctrine cannot bind VECTOR values, so vectors pass VEC_FromText() as bound JSON text.
 *
 * @internal
 */
final readonly class EmbeddingRepository
{
    public const INDEX_TABLE = 'tx_kesearch_index';

    /**
     * Condition for queries that join the embeddings as "e", like
     * SemanticSearch::nearest(): the embedding was calculated from the current
     * text of its record. EmbeddingSynchronizer stores this hash.
     */
    public const IS_CURRENT = "e.content_hash = SHA2(CONCAT(COALESCE(tx_kesearch_index.title, ''), CHAR(0), COALESCE(tx_kesearch_index.content, '')), 256)";

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param list<int> $indexUids
     * @return array<int, string> content hash by index uid
     */
    public function storedHashes(array $indexUids): array
    {
        $queryBuilder = $this->queryBuilder();
        $rows = $queryBuilder
            ->select('index_uid', 'content_hash')
            ->from(EmbeddingSchema::TABLE)
            ->where($queryBuilder->expr()->in(
                'index_uid',
                $queryBuilder->createNamedParameter($indexUids, Connection::PARAM_INT_ARRAY),
            ))
            ->groupBy('index_uid', 'content_hash')
            ->executeQuery()
            ->fetchAllAssociative();

        $hashes = [];
        foreach ($rows as $row) {
            $hashes[(int)$row['index_uid']] = (string)$row['content_hash'];
        }

        return $hashes;
    }

    /**
     * In one transaction, so a search never sees old and new chunks of a record mixed.
     *
     * @param list<Embedding> $embeddings in the order of the chunks
     */
    public function replaceChunks(int $indexUid, string $contentHash, array $embeddings): void
    {
        $this->connection()->transactional(static function (Connection $connection) use ($indexUid, $contentHash, $embeddings): void {
            $connection->delete(EmbeddingSchema::TABLE, ['index_uid' => $indexUid]);
            foreach ($embeddings as $chunk => $embedding) {
                $connection->executeStatement(
                    sprintf(
                        'INSERT INTO %s (index_uid, chunk, content_hash, model, %s) VALUES (?, ?, ?, ?, VEC_FromText(?))',
                        EmbeddingSchema::TABLE,
                        EmbeddingSchema::VECTOR_COLUMN,
                    ),
                    [$indexUid, $chunk, $contentHash, $embedding->model, $embedding->toVectorText()],
                    [Connection::PARAM_INT, Connection::PARAM_INT],
                );
            }
        });
    }

    public function deleteFor(int $indexUid): void
    {
        $this->connection()->delete(EmbeddingSchema::TABLE, ['index_uid' => $indexUid]);
    }

    /**
     * ke_search deletes index records without telling anyone, so their embeddings are
     * found by what is missing.
     */
    public function deleteOrphans(): int
    {
        return (int)$this->connection()->executeStatement(sprintf(
            'DELETE e FROM %s e LEFT JOIN %s i ON i.uid = e.index_uid WHERE i.uid IS NULL',
            EmbeddingSchema::TABLE,
            self::INDEX_TABLE,
        ));
    }

    /**
     * Vectors of different models cannot be compared.
     */
    public function deleteOtherModels(string $model): int
    {
        $queryBuilder = $this->queryBuilder();

        return $queryBuilder
            ->delete(EmbeddingSchema::TABLE)
            ->where($queryBuilder->expr()->neq('model', $queryBuilder->createNamedParameter($model)))
            ->executeStatement();
    }

    /**
     * Whether the semantic query finds any chunk within the given visibility of the
     * index.
     *
     * @param string $where a WHERE of tx_kesearch_index, as SemanticSearch::nearest() takes it
     */
    public function hasEmbeddings(string $model, string $where): bool
    {
        return (bool)$this->connection()->executeQuery(
            sprintf(
                'SELECT 1 FROM %3$s e INNER JOIN %1$s ON %1$s.uid = e.index_uid WHERE e.model = ? AND e.%4$s IS NOT NULL AND (%2$s) LIMIT 1',
                self::INDEX_TABLE,
                $where,
                EmbeddingSchema::TABLE,
                EmbeddingSchema::VECTOR_COLUMN,
            ),
            [$model],
        )->fetchOne();
    }

    /**
     * @param string $where a WHERE of tx_kesearch_index, as SemanticSearch::nearest() takes it
     * @return list<list<float>> the vectors of all chunks of the matching records
     */
    public function findVectors(string $model, string $where): array
    {
        $vectors = $this->connection()->executeQuery(
            sprintf(
                'SELECT e.%4$s FROM %3$s e INNER JOIN %1$s ON %1$s.uid = e.index_uid WHERE e.model = ? AND (%2$s)',
                self::INDEX_TABLE,
                $where,
                EmbeddingSchema::TABLE,
                EmbeddingSchema::VECTOR_COLUMN,
            ),
            [$model],
        )->fetchFirstColumn();

        // MariaDB returns a vector as 32-bit little-endian floats.
        return array_map(static fn (mixed $vector): array => array_values(unpack('g*', (string)$vector) ?: []), $vectors);
    }

    /**
     * The indexer can change a record after it was ranked, so the condition is
     * checked again.
     *
     * @param non-empty-list<int> $indexUids
     * @param string $where a WHERE of tx_kesearch_index, as SemanticSearch::nearest() takes it
     * @return list<int> the pages the matching records link to, each once and in the given order
     */
    public function findTargetPages(array $indexUids, string $where): array
    {
        $targetPages = $this->connection()->executeQuery(
            sprintf(
                'SELECT %1$s.uid, %1$s.targetpid FROM %3$s e INNER JOIN %1$s ON %1$s.uid = e.index_uid WHERE e.index_uid IN (?) AND (%2$s)',
                self::INDEX_TABLE,
                $where,
                EmbeddingSchema::TABLE,
            ),
            [$indexUids],
            [Connection::PARAM_INT_ARRAY],
        )->fetchAllKeyValue();

        return array_values(array_unique(array_map(
            static fn (int $uid): int => (int)$targetPages[$uid],
            array_filter($indexUids, static fn (int $uid): bool => isset($targetPages[$uid])),
        )));
    }

    public function countRecords(string $model): int
    {
        $queryBuilder = $this->queryBuilder();

        return (int)$queryBuilder
            ->selectLiteral('COUNT(DISTINCT index_uid)')
            ->from(EmbeddingSchema::TABLE)
            ->where($queryBuilder->expr()->eq('model', $queryBuilder->createNamedParameter($model)))
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * Records without any text get no embedding, so they do not count.
     */
    public function countRecordsWithoutEmbedding(string $model): int
    {
        return (int)$this->connection()->executeQuery(
            sprintf(
                "SELECT COUNT(*) FROM %s i WHERE CONCAT(i.title, COALESCE(i.content, '')) REGEXP '[^[:space:]]' AND NOT EXISTS (SELECT 1 FROM %s e WHERE e.index_uid = i.uid AND e.model = ?)",
                self::INDEX_TABLE,
                EmbeddingSchema::TABLE,
            ),
            [$model],
        )->fetchOne();
    }

    private function queryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(EmbeddingSchema::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(EmbeddingSchema::TABLE);
    }
}
