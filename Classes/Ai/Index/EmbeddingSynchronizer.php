<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Index;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;

/**
 * Compares a hash of each index record's text with the stored one instead of hooking
 * into the indexer: ke_search has no event after a record is written, and a comparison
 * can be repeated or interrupted at any time. Only new and changed records are sent to
 * the provider.
 *
 * @internal
 */
final readonly class EmbeddingSynchronizer
{
    private const RECORDS_PER_BATCH = 50;

    /**
     * Fewer requests save time, larger batches hardly any more.
     */
    private const CHUNKS_PER_REQUEST = 32;

    /**
     * One record the provider refuses must not stop the run, a provider that is down must.
     */
    private const MAX_FAILURES_IN_A_ROW = 5;

    public function __construct(
        private ConnectionPool $connectionPool,
        private EmbeddingSchema $schema,
        private EmbeddingRepository $repository,
        private EmbeddingProviderInterface $embeddingProvider,
        private ContentChunker $chunker,
    ) {
    }

    /**
     * @param bool $all also embeds unchanged records, for example after switching to a provider with the same model name
     * @throws EmbeddingFailedException when b13/aim is not available
     * @throws EmbeddingSchemaException
     */
    public function synchronise(bool $all = false): SynchronisationResult
    {
        if ($this->embeddingProvider instanceof UnavailableEmbeddingProvider) {
            throw UnavailableEmbeddingProvider::unavailable();
        }
        $this->schema->ensureVectorColumn($this->embeddingProvider->dimensions());
        $result = new SynchronisationResult();
        $result->removed = $this->repository->deleteOtherModels($this->embeddingProvider->model())
            + $this->repository->deleteOrphans();
        $failuresInARow = 0;

        foreach ($this->indexRecordBatches() as $records) {
            $storedHashes = $all ? [] : $this->repository->storedHashes(array_keys($records));
            foreach ($records as $uid => $record) {
                $hash = hash('sha256', $record['title'] . "\0" . $record['content']);
                if (($storedHashes[$uid] ?? null) === $hash) {
                    $result->unchanged++;
                    continue;
                }

                $chunks = $this->chunker->chunk($record['title'], $record['content']);
                if ($chunks === []) {
                    $this->repository->deleteFor($uid);
                    continue;
                }

                try {
                    $this->repository->replaceChunks($uid, $hash, $this->embed($chunks));
                } catch (EmbeddingFailedException $exception) {
                    $result->failures[$uid] = $exception->getMessage();
                    if (++$failuresInARow === self::MAX_FAILURES_IN_A_ROW) {
                        $result->aborted = true;
                        return $result;
                    }
                    continue;
                }
                $failuresInARow = 0;
                $result->embedded++;
                $result->chunks += count($chunks);
            }
        }

        return $result;
    }

    /**
     * @param list<string> $chunks
     * @return list<Embedding>
     */
    private function embed(array $chunks): array
    {
        $embeddings = [];
        foreach (array_chunk($chunks, self::CHUNKS_PER_REQUEST) as $request) {
            array_push($embeddings, ...$this->embeddingProvider->embedBatch($request));
        }

        return $embeddings;
    }

    /**
     * @return \Generator<array<int, array{title: string, content: string}>>
     */
    private function indexRecordBatches(): \Generator
    {
        $lastUid = 0;
        do {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(EmbeddingRepository::INDEX_TABLE);
            $queryBuilder->getRestrictions()->removeAll();
            $rows = $queryBuilder
                ->select('uid', 'title', 'content')
                ->from(EmbeddingRepository::INDEX_TABLE)
                ->where($queryBuilder->expr()->gt('uid', $queryBuilder->createNamedParameter($lastUid, Connection::PARAM_INT)))
                ->orderBy('uid')
                ->setMaxResults(self::RECORDS_PER_BATCH)
                ->executeQuery()
                ->fetchAllAssociative();

            $records = [];
            foreach ($rows as $row) {
                $lastUid = (int)$row['uid'];
                $records[$lastUid] = ['title' => (string)$row['title'], 'content' => (string)$row['content']];
            }
            if ($records !== []) {
                yield $records;
            }
        } while (count($rows) === self::RECORDS_PER_BATCH);
    }
}
