<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * @internal
 */
final readonly class ConfigurationFile
{
    /**
     * @param string $name how messages and the tracking table refer to the file
     */
    public function __construct(
        public string $path,
        public string $name,
        public bool $isProjectFile,
    ) {
    }
}
