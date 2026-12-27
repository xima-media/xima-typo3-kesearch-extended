<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * A row the files of a site define.
 */
final readonly class ManagedRecord
{
    /**
     * @param array<string, int|string> $columns
     */
    public function __construct(
        public int $language,
        public array $columns,
        public Definition $definition,
    ) {
    }

    public function identity(): string
    {
        return $this->definition->key . '@' . $this->language;
    }
}
