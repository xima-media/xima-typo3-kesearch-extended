<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Api;

/**
 * The configuration of a ke_search plugin as the plugin itself reads it.
 *
 * @internal
 */
final readonly class SearchPlugin
{
    /**
     * @param array<string, mixed> $configuration the values of the plugin form, with the defaults of ke_search
     * @param string $startingPoints comma-separated storage folders including their subpages
     */
    public function __construct(
        public array $configuration,
        public string $startingPoints,
    ) {
    }
}
