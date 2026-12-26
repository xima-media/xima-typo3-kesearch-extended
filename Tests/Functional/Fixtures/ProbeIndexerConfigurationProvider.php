<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use Tpwd\KeSearch\IndexerConfiguration\IndexerConfigurationProviderInterface;

/**
 * Provides the indexer configurations a test sets, in the shape ke_search
 * gives YAML configurations to the indexers.
 */
final class ProbeIndexerConfigurationProvider implements IndexerConfigurationProviderInterface
{
    /**
     * @var list<array<string, mixed>>
     */
    public static array $configurations = [];

    /**
     * @return list<array<string, mixed>>
     */
    public function getConfigurations(): array
    {
        return self::$configurations;
    }
}
