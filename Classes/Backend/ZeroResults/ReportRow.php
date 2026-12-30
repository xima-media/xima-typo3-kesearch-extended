<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ZeroResults;

/**
 * @internal
 */
final readonly class ReportRow
{
    public function __construct(
        public string $phrase,
        public int $startingPoint,
        public int $searches,
        public int $days,
        public int $lastSearch,
        public ?string $synonymUrl,
        public ?string $keywordUrl,
        public bool $dismissible,
    ) {
    }
}
