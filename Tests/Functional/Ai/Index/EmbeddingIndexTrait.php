<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index;

use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Index\ContentChunker;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSynchronizer;

/**
 * Vector tests need MariaDB 11.8 or later. CI runs them in the jobs with AiM, where a
 * skipped test fails the job.
 */
trait EmbeddingIndexTrait
{
    protected function skipWithoutVectorSupport(): void
    {
        if (!$this->get(EmbeddingSchema::class)->databaseSupportsVectors()) {
            self::markTestSkipped('The database has no VECTOR type.');
        }
    }

    protected function createIndexRecord(string $title, string $content): int
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable(EmbeddingRepository::INDEX_TABLE);
        $connection->insert(EmbeddingRepository::INDEX_TABLE, [
            'pid' => 1,
            'title' => $title,
            'content' => $content,
            'type' => 'page',
            'targetpid' => 1,
            'tstamp' => time(),
            'crdate' => time(),
        ]);

        return (int)$connection->lastInsertId();
    }

    protected function updateIndexRecord(int $uid, string $title, string $content): void
    {
        $this->get(ConnectionPool::class)
            ->getConnectionForTable(EmbeddingRepository::INDEX_TABLE)
            ->update(EmbeddingRepository::INDEX_TABLE, ['title' => $title, 'content' => $content], ['uid' => $uid]);
    }

    /**
     * @return list<array{chunk: int, model: string, vector: list<float>}>
     */
    protected function storedChunks(int $indexUid): array
    {
        $rows = $this->get(ConnectionPool::class)->getConnectionForTable(EmbeddingSchema::TABLE)->executeQuery(
            sprintf('SELECT chunk, model, VEC_ToText(embedding) AS vector_text FROM %s WHERE index_uid = ? ORDER BY chunk', EmbeddingSchema::TABLE),
            [$indexUid],
        )->fetchAllAssociative();

        return array_map(static fn (array $row): array => [
            'chunk' => (int)$row['chunk'],
            'model' => (string)$row['model'],
            'vector' => json_decode((string)$row['vector_text'], true, 2, JSON_THROW_ON_ERROR),
        ], $rows);
    }

    protected function synchronizer(EmbeddingProviderInterface $embeddingProvider): EmbeddingSynchronizer
    {
        return new EmbeddingSynchronizer(
            $this->get(ConnectionPool::class),
            $this->get(EmbeddingSchema::class),
            $this->get(EmbeddingRepository::class),
            $embeddingProvider,
            new ContentChunker(),
        );
    }
}
