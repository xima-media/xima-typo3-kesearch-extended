<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * A retryable error depends on data outside the files, which can appear without
 * a file changing.
 *
 * @internal
 */
final readonly class ConfigurationError implements \Stringable
{
    public function __construct(
        public string $file,
        public string $yamlPath,
        public string $message,
        public bool $retryable = false,
    ) {
    }

    public function __toString(): string
    {
        return implode(': ', array_filter([$this->file, $this->yamlPath, $this->message]));
    }
}
