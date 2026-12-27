<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The records of one section of the files.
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
     * @param \Closure(array<string, mixed>): bool $collides whether a record with the same identity is a conflict
     * @return array<string, mixed>|ConfigurationError|null null to create a record
     */
    public function findAdoptable(ManagedRecord $record, ?array $parent, \Closure $isFree, \Closure $collides): array|ConfigurationError|null;

    /**
     * Finds a record created by hand that collides with one a file already owns.
     *
     * @param \Closure(array<string, mixed>): bool $collides whether a record with the same identity is a conflict
     */
    public function findConflict(ManagedRecord $record, \Closure $collides): ?ConfigurationError;
}
