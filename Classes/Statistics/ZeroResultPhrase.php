<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Statistics;

/**
 * @internal
 */
final readonly class ZeroResultPhrase
{
    public function __construct(
        public string $phrase,
        public int $startingPoint,
        public int $searches,
        public int $days,
        public int $lastSearch,
    ) {
    }
}
