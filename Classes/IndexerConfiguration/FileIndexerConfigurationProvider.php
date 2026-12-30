<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\IndexerConfiguration;

use Tpwd\KeSearch\IndexerConfiguration\IndexerConfigurationNormalizer;
use Tpwd\KeSearch\IndexerConfiguration\IndexerConfigurationProviderInterface;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;

/**
 * Gives ke_search the last valid state of the indexer configuration files. It
 * never reads the files, so a broken one cannot change an indexing run.
 *
 * @internal
 */
final readonly class FileIndexerConfigurationProvider implements IndexerConfigurationProviderInterface
{
    public function __construct(
        private ManagedRecordRepository $repository,
        private IndexerConfigurationNormalizer $normalizer,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getConfigurations(): array
    {
        $configurations = [];
        foreach ($this->repository->findTracking(IndexerDefinitions::TABLE) as $row) {
            if ($row['source_file'] === '' || (string)$row['payload'] === '') {
                continue;
            }
            $payload = (array)json_decode((string)$row['payload'], true, flags: JSON_THROW_ON_ERROR);
            $configuration = $this->normalizer->normalize($payload, (string)$row['source_file']);
            if ($configuration !== null) {
                $configurations[] = $configuration;
            }
        }

        return $configurations;
    }
}
