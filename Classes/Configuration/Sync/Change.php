<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * One planned write: to a record, to its tracking row or to both.
 *
 * @internal
 */
final readonly class Change
{
    /**
     * @param string $action what is reported, empty if only the tracking row changes
     * @param string $key table and identity of the record
     * @param int $recordUid 0 for a record to create
     * @param array<string, int|string|Reference> $columns columns to write to the record
     * @param array<string, int|string|Reference> $tracking columns to write to the tracking row, none if empty
     * @param int $trackingUid 0 for a tracking row to create
     * @param list<int> $pageIds pages whose caches the write affects
     * @param array<string, int|string|Reference> $managedColumns all columns the file manages
     * @param bool $affectsIndex whether index rows only follow with the next indexing run
     * @param array<string, mixed> $payload configuration to store in the tracking row, with references
     * @param list<int> $unprotectedFolders storage folders whose protected page rows are stale from now on
     */
    public function __construct(
        public string $action,
        public string $table,
        public string $key,
        public int $recordUid,
        public array $columns,
        public array $tracking,
        public int $trackingUid,
        public array $pageIds = [],
        public array $managedColumns = [],
        public bool $affectsIndex = false,
        public array $payload = [],
        public array $unprotectedFolders = [],
    ) {
    }

    public function identity(): string
    {
        return substr($this->key, strlen($this->table) + 1);
    }

    /**
     * The hash of a record as the files define it, without the uids a list keeps
     * although no file defines them.
     *
     * @param array<string, int|string|Reference> $columns
     * @param array<string, int> $uids by table and identity
     */
    public static function recordHash(array $columns, array $uids): string
    {
        $defined = array_map(static fn (int|string|Reference $value): int|string|Reference => $value instanceof Reference
            ? new Reference($value->table, array_values(array_filter($value->entries, is_string(...))))
            : $value, $columns);
        $resolved = (array)Reference::resolveColumns($defined, $uids);

        return self::hash($resolved, $resolved);
    }

    /**
     * Hash of the columns the file manages, as they are in the given record.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $columns
     */
    public static function hash(array $row, array $columns): string
    {
        $values = array_map(static fn (string $column): string => (string)$row[$column], array_keys($columns));

        return hash('sha256', (string)json_encode($values));
    }
}
