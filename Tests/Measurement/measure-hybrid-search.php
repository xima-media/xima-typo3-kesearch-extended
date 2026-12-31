<?php

declare(strict_types=1);

/**
 * Measures the hybrid search in the DDEV demo, see Documentation/AiFeatures/OperatingHybridSearch.rst.
 *
 *   ddev exec php Tests/Measurement/measure-hybrid-search.php corpus [--hash-provider]
 *   ddev exec php Tests/Measurement/measure-hybrid-search.php scale [--records=1000,10000,50000]
 *
 * "corpus" embeds the neutral corpus with the configured AI provider and runs its
 * searches. --hash-provider replaces the provider with vectors derived from a hash,
 * which only checks the script: its distances and matches mean nothing.
 * "scale" needs no provider: it times the query for the nearest records against index
 * sizes, with random vectors of the configured dimensions.
 *
 * Both add rows of the type "measurement" to the index of the instance and remove them
 * afterwards. They refuse to run outside DDEV.
 */

use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Hybrid\SemanticSearch;
use Xima\XimaTypo3KesearchExtended\Ai\Index\ContentChunker;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\FreshnessModifier;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingFactorModifier;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\HashEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Measurement\MeasurementCorpus;

const MEASUREMENT_TYPE = 'measurement';
const MEASUREMENT_WHERE = "tx_kesearch_index.type = 'measurement'";
const CHUNKS_PER_REQUEST = 32;
const NEAREST = 5;
const RANDOM_MODEL = 'measurement-random';
const SCALE_SEARCHES = 20;
const INSERTS_PER_STATEMENT = 200;

if (getenv('IS_DDEV_PROJECT') !== 'true') {
    fwrite(STDERR, "The measurement writes to the search index and only runs in the DDEV demo of this repository.\n");
    exit(1);
}

$classLoader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
SystemEnvironmentBuilder::run(0, SystemEnvironmentBuilder::REQUESTTYPE_CLI);
Bootstrap::init($classLoader);

$mode = $argv[1] ?? '';
$options = array_slice($argv, 2);
$connectionPool = GeneralUtility::makeInstance(ConnectionPool::class);
$connection = $connectionPool->getConnectionForTable(EmbeddingSchema::TABLE);
$featureSettings = GeneralUtility::makeInstance(FeatureSettings::class);
$semanticSearch = new SemanticSearch(
    $connectionPool,
    new RankingFactorModifier($featureSettings),
    new FreshnessModifier($featureSettings, new IndexSchema($connectionPool), $connectionPool, GeneralUtility::makeInstance(Context::class), new NullLogger()),
);
$schema = new EmbeddingSchema($connectionPool);

$exitCode = 0;
removeMeasurementRows($connection);
try {
    match ($mode) {
        'corpus' => measureCorpus($connection, $schema, $semanticSearch, in_array('--hash-provider', $options, true)),
        'scale' => measureScale($connection, $schema, $semanticSearch, recordCounts($options)),
        default => throw new InvalidArgumentException('Usage: measure-hybrid-search.php corpus [--hash-provider] | scale [--records=1000,10000,50000]', 1798300010),
    };
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    $exitCode = 1;
} finally {
    removeMeasurementRows($connection);
}
exit($exitCode);

function measureCorpus(Connection $connection, EmbeddingSchema $schema, SemanticSearch $semanticSearch, bool $hashProvider): void
{
    $configuration = new EmbeddingConfiguration(GeneralUtility::makeInstance(ExtensionConfiguration::class));
    $provider = $hashProvider
        ? new HashEmbeddingProvider($configuration->dimensions(), 'hash-check')
        : GeneralUtility::getContainer()->get(EmbeddingProviderInterface::class);
    if ($provider instanceof UnavailableEmbeddingProvider) {
        throw UnavailableEmbeddingProvider::unavailable();
    }
    $schema->ensureVectorColumn($provider->dimensions());
    $repository = new EmbeddingRepository(GeneralUtility::makeInstance(ConnectionPool::class));
    $chunker = new ContentChunker();

    $uidByTitle = [];
    $chunkCount = 0;
    $characters = 0;
    $requests = 0;
    $embeddingTime = 0.0;
    foreach (MeasurementCorpus::records() as $record) {
        $uid = insertIndexRow($connection, $record['title'], $record['content']);
        $uidByTitle[$record['title']] = $uid;
        $chunks = $chunker->chunk($record['title'], $record['content']);
        $embeddings = [];
        foreach (array_chunk($chunks, CHUNKS_PER_REQUEST) as $request) {
            $start = hrtime(true);
            array_push($embeddings, ...$provider->embedBatch($request));
            $embeddingTime += milliseconds($start);
            $requests++;
        }
        $repository->replaceChunks($uid, hash('sha256', $record['title'] . "\0" . $record['content']), $embeddings);
        $chunkCount += count($chunks);
        $characters += array_sum(array_map(mb_strlen(...), $chunks));
    }

    printf("Model: %s, %d dimensions\n\n", $provider->model(), $provider->dimensions());
    printf("Embedding the corpus\n");
    printf("  records %d, chunks %d, requests %d, characters sent %d\n", count($uidByTitle), $chunkCount, $requests, $characters);
    printf("  provider time %.0f ms in total, %.1f ms per chunk\n\n", $embeddingTime, $embeddingTime / max(1, $chunkCount));

    $titleByUid = array_flip($uidByTitle);
    $rows = [];
    $embedTimes = [];
    $searchTimes = [];
    $hitsAtOne = 0;
    $hitsAtNearest = 0;
    $relevantDistances = [];
    $unrelatedDistances = [];
    foreach (MeasurementCorpus::queries() as $query) {
        $start = hrtime(true);
        $embedding = $provider->embed($query['query']);
        $embedTimes[] = milliseconds($start);
        $start = hrtime(true);
        $nearest = $semanticSearch->nearest($embedding, MEASUREMENT_WHERE, NEAREST, 0.0);
        $searchTimes[] = milliseconds($start);
        $distances = distances($connection, $embedding);

        if ($query['expected'] === '') {
            $closest = (float)reset($distances);
            $unrelatedDistances[] = $closest;
            $rows[] = [$query['query'], '(none)', '-', sprintf('%.3f', $closest), $titleByUid[(int)array_key_first($distances)] ?? ''];
            continue;
        }

        $expectedUid = $uidByTitle[$query['expected']];
        $position = array_search($expectedUid, $nearest, true);
        $rank = $position === false ? '-' : (string)($position + 1);
        $hitsAtOne += $position === 0 ? 1 : 0;
        $hitsAtNearest += $position === false ? 0 : 1;
        $relevantDistances[] = $distances[$expectedUid];
        $rows[] = [$query['query'], $query['expected'], $rank, sprintf('%.3f', $distances[$expectedUid]), $titleByUid[(int)array_key_first($distances)] ?? ''];
    }

    printf("Searches: rank of the expected record among the %d nearest, cosine distance of the expected record (without one: of the nearest record), nearest record\n", NEAREST);
    foreach ($rows as $row) {
        printf("  %-40s %-36s %4s %7s  %s\n", ...$row);
    }
    printf("\n  expected record first: %d of %d, among the %d nearest: %d of %d\n", $hitsAtOne, count($relevantDistances), NEAREST, $hitsAtNearest, count($relevantDistances));
    printf("  distance of the expected record: median %.3f, highest %.3f\n", median($relevantDistances), max($relevantDistances ?: [0.0]));
    printf("  distance of the nearest record for searches without match: median %.3f, lowest %.3f\n", median($unrelatedDistances), min($unrelatedDistances ?: [0.0]));
    printf("  embedding one search: median %.1f ms; finding the nearest records: median %.1f ms\n", median($embedTimes), median($searchTimes));
}

/**
 * @param list<int> $recordCounts
 */
function measureScale(Connection $connection, EmbeddingSchema $schema, SemanticSearch $semanticSearch, array $recordCounts): void
{
    $dimensions = (new EmbeddingConfiguration(GeneralUtility::makeInstance(ExtensionConfiguration::class)))->dimensions();
    $schema->ensureVectorColumn($dimensions);
    mt_srand(1);

    printf("Random vectors, %d dimensions, one chunk per record, %d searches per size\n", $dimensions, SCALE_SEARCHES);
    printf("Vector data per chunk: %d bytes, without the vector index and the row\n\n", vectorBytes($connection, $dimensions));
    printf("  %8s  %12s  %12s\n", 'records', 'median ms', 'slowest ms');
    $inserted = 0;
    foreach ($recordCounts as $recordCount) {
        while ($inserted < $recordCount) {
            $batch = min(INSERTS_PER_STATEMENT, $recordCount - $inserted);
            insertRandomRecords($connection, $batch, $dimensions);
            $inserted += $batch;
        }

        $times = [];
        for ($i = 0; $i < SCALE_SEARCHES; $i++) {
            $search = new Embedding(randomVector($dimensions), RANDOM_MODEL);
            $start = hrtime(true);
            $semanticSearch->nearest($search, MEASUREMENT_WHERE, 20, 0.0);
            $times[] = milliseconds($start);
        }
        printf("  %8d  %12.1f  %12.1f\n", $recordCount, median($times), max($times));
    }
}

function insertIndexRow(Connection $connection, string $title, string $content): int
{
    $connection->insert('tx_kesearch_index', [
        'pid' => 0,
        'title' => $title,
        'content' => $content,
        'type' => MEASUREMENT_TYPE,
        'fe_group' => '',
    ]);

    return (int)$connection->lastInsertId();
}

function insertRandomRecords(Connection $connection, int $count, int $dimensions): void
{
    $embeddingRows = [];
    $parameters = [];
    for ($i = 0; $i < $count; $i++) {
        $uid = insertIndexRow($connection, 'Record', '');
        $embeddingRows[] = '(?, 0, ?, ?, VEC_FromText(?))';
        array_push($parameters, $uid, '', RANDOM_MODEL, json_encode(randomVector($dimensions), JSON_THROW_ON_ERROR));
    }
    $connection->executeStatement(
        sprintf(
            'INSERT INTO %s (index_uid, chunk, content_hash, model, %s) VALUES %s',
            EmbeddingSchema::TABLE,
            EmbeddingSchema::VECTOR_COLUMN,
            implode(', ', $embeddingRows),
        ),
        $parameters,
    );
}

/**
 * @return list<float>
 */
function randomVector(int $dimensions): array
{
    $vector = [];
    for ($i = 0; $i < $dimensions; $i++) {
        $vector[] = mt_rand() / mt_getrandmax() * 2 - 1;
    }
    $length = sqrt(array_sum(array_map(static fn (float $value): float => $value * $value, $vector)));

    return array_map(static fn (float $value): float => $value / $length, $vector);
}

/**
 * @return array<int, float> cosine distance of the closest chunk by index uid, closest first
 */
function distances(Connection $connection, Embedding $search): array
{
    $rows = $connection->executeQuery(
        sprintf(
            'SELECT e.index_uid, MIN(VEC_DISTANCE_COSINE(e.%s, search.embedding)) AS distance'
            . ' FROM (SELECT VEC_FromText(?) AS embedding) search INNER JOIN %s e'
            . ' INNER JOIN tx_kesearch_index ON tx_kesearch_index.uid = e.index_uid'
            . ' WHERE e.model = ? AND %s GROUP BY e.index_uid ORDER BY distance, e.index_uid',
            EmbeddingSchema::VECTOR_COLUMN,
            EmbeddingSchema::TABLE,
            MEASUREMENT_WHERE,
        ),
        [$search->toVectorText(), $search->model],
    )->fetchAllKeyValue();

    return array_map(floatval(...), $rows);
}

function vectorBytes(Connection $connection, int $dimensions): int
{
    return (int)$connection->executeQuery(
        'SELECT LENGTH(VEC_FromText(?))',
        [json_encode(array_fill(0, $dimensions, 0.5), JSON_THROW_ON_ERROR)],
    )->fetchOne();
}

function removeMeasurementRows(Connection $connection): void
{
    $connection->executeStatement(sprintf(
        'DELETE e FROM %s e INNER JOIN tx_kesearch_index ON tx_kesearch_index.uid = e.index_uid WHERE %s',
        EmbeddingSchema::TABLE,
        MEASUREMENT_WHERE,
    ));
    $connection->delete('tx_kesearch_index', ['type' => MEASUREMENT_TYPE]);
}

/**
 * @param list<string> $options
 * @return list<int>
 */
function recordCounts(array $options): array
{
    $counts = [1000, 10000, 50000];
    foreach ($options as $option) {
        if (str_starts_with($option, '--records=')) {
            $counts = array_map(intval(...), explode(',', substr($option, strlen('--records='))));
        }
    }
    $counts = array_values(array_filter($counts, static fn (int $count): bool => $count > 0));
    sort($counts);

    return $counts;
}

function milliseconds(int|float $start): float
{
    return (hrtime(true) - $start) / 1e6;
}

/**
 * @param list<float> $values
 */
function median(array $values): float
{
    if ($values === []) {
        return 0.0;
    }
    sort($values);
    $middle = intdiv(count($values), 2);

    return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
}
