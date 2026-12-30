<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * A row the files of a site define.
 *
 * @internal
 */
final readonly class ManagedRecord
{
    /**
     * @param array<string, int|string|Reference> $columns
     * @param string $parent key of the record a translation or filter option belongs to
     * @param list<string> $copiedColumns columns the translations take over from this record
     * @param int $replaces uid of the record the file takes over explicitly
     * @param array<string, string> $initialColumns columns only a new record gets, editors own them afterwards
     */
    public function __construct(
        public string $table,
        public string $identity,
        public int $language,
        public array $columns,
        public Definition $definition,
        public string $parent = '',
        public array $copiedColumns = [],
        public int $replaces = 0,
        public array $initialColumns = [],
    ) {
    }

    public function key(): string
    {
        return $this->table . '|' . $this->identity;
    }

    /**
     * @return int|Reference 0 without a parent
     */
    public function parentUid(): int|Reference
    {
        if ($this->parent === '') {
            return 0;
        }
        [$table, $identity] = explode('|', $this->parent, 2);

        return new Reference($table, [$identity]);
    }

    /**
     * @return string the value of a column the files define, empty for a reference
     */
    public function value(string $column): string
    {
        $value = $this->columns[$column];

        return $value instanceof Reference ? '' : (string)$value;
    }
}
