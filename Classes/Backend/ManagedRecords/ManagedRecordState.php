<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords;

/**
 * @internal
 */
final readonly class ManagedRecordState
{
    /**
     * @param string $sourceFile empty once the definition is gone
     * @param list<string>|null $columns columns the file manages, null for the whole record
     */
    public function __construct(
        public ManagedStatus $status,
        public string $sourceFile = '',
        public ?array $columns = [],
    ) {
    }
}
