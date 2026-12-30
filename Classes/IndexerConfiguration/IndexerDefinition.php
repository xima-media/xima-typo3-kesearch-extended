<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\IndexerConfiguration;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;

/**
 * A valid indexer configuration of the files.
 *
 * @internal
 */
final readonly class IndexerDefinition
{
    /**
     * @param array<string, mixed> $configuration as in a YAML file of ke_search, the filter option still as reference
     * @param int $replaces uid of the record the file takes over explicitly
     */
    public function __construct(
        public Definition $definition,
        public array $configuration,
        public int $replaces = 0,
    ) {
    }
}
