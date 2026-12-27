<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * One planned write: to a record, to its tracking row or to both.
 */
final readonly class Change
{
    /**
     * @param string $action what is reported, empty if only the tracking row changes
     * @param int $recordUid 0 for a record to create
     * @param array<string, int|string> $columns columns to write to the record
     * @param array<string, int|string> $tracking columns to write to the tracking row
     * @param int $trackingUid 0 for a tracking row to create
     * @param list<int> $pageIds pages whose caches the write affects
     */
    public function __construct(
        public string $action,
        public string $identity,
        public int $recordUid,
        public array $columns,
        public array $tracking,
        public int $trackingUid,
        public array $pageIds = [],
    ) {
    }
}
