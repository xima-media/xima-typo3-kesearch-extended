<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The records of one section of the files.
 *
 * @internal
 */
interface RecordType
{
    public function section(): string;

    /**
     * @return string the table whose identities start with the key of a definition
     */
    public function table(): string;

    /**
     * @param list<Definition> $definitions
     * @return array{list<ManagedRecord>, list<ConfigurationError>, list<string>} records with parents first, errors, warnings
     */
    public function build(array $definitions, Site $site, int $storagePid): array;

    /**
     * Finds the record created by hand that a definition takes over.
     *
     * @param array<string, mixed>|null $parent record of the parent, if it exists
     * @param \Closure(int): bool $isFree whether no file owns the record with this uid
     * @param \Closure(string, array<string, mixed>): bool $collides whether a record of a table, which has the same identity, is a conflict
     * @param FilterOptions $existingOptions options as they are before the plan is written
     * @return array<string, mixed>|ConfigurationError|null null to create a record
     */
    public function findAdoptable(ManagedRecord $record, ?array $parent, \Closure $isFree, \Closure $collides, FilterOptions $existingOptions): array|ConfigurationError|null;

    /**
     * Finds what keeps the files from owning a record, also one they already own.
     *
     * @param array<string, mixed>|null $parent record of the parent, if it exists
     * @param array<string, mixed>|null $current record of the definition, if it exists
     * @param \Closure(string, array<string, mixed>): bool $collides
     * @param FilterOptions $existingOptions options as they are before the plan is written
     */
    public function findConflict(ManagedRecord $record, ?array $parent, ?array $current, \Closure $collides, FilterOptions $existingOptions): ?ConfigurationError;
}
