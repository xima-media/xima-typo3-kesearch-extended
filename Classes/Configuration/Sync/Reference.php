<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * A column that holds the uids of other managed records, which may only exist
 * after they were inserted.
 *
 * @internal
 */
final readonly class Reference
{
    /**
     * @param list<int|string> $entries uids, or identities of records defined in the files
     * @param bool $keepsOthers whether uids in the record that no file defines stay in the list
     */
    public function __construct(
        public string $table,
        public array $entries,
        public bool $keepsOthers = false,
    ) {
    }

    /**
     * @param array<string, int> $uids by table and identity
     * @return string|null null while a referenced record does not exist yet
     */
    public function resolve(array $uids): ?string
    {
        $resolved = [];
        foreach ($this->entries as $entry) {
            $uid = is_int($entry) ? $entry : $uids[$this->table . '|' . $entry] ?? null;
            if ($uid === null) {
                return null;
            }
            $resolved[] = $uid;
        }

        return implode(',', $resolved);
    }

    /**
     * @template T
     * @param array<string, T|self> $columns
     * @param array<string, int> $uids by table and identity
     * @return array<string, T|string>|null null while a referenced record does not exist yet
     */
    public static function resolveColumns(array $columns, array $uids): ?array
    {
        $resolved = [];
        foreach ($columns as $column => $value) {
            $value = $value instanceof self ? $value->resolve($uids) : $value;
            if ($value === null) {
                return null;
            }
            $resolved[$column] = $value;
        }

        return $resolved;
    }
}
