<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * Compares the records the files of a site define with the database. Nothing is
 * written here, so a dry run plans the same changes.
 *
 * @internal
 */
final readonly class ChangePlanner
{
    private const INDEXED_COLUMNS = ['tag', 'automated_tagging', 'automated_tagging_exclude', 'hidden', 'deleted'];

    public function __construct(
        private ManagedRecordRepository $repository,
    ) {
    }

    /**
     * @param list<ManagedRecord> $records with parents first
     * @param array<string, RecordType> $types by table
     * @param array<string, Definition> $disabled by table and key
     * @param list<string> $releasedSites sites whose records are free to adopt
     * @return array{list<Change>, array<string, int>, list<ConfigurationError>} changes, uids of existing records, errors
     */
    public function plan(string $site, array $records, array $types, array $disabled, array $releasedSites): array
    {
        $existingOptions = new FilterOptions($this->repository);
        $defined = [];
        $reserved = [];
        $optionKeys = [];
        foreach ($records as $record) {
            $defined[$record->key()] = true;
            if ($record->table === FilterRecords::OPTION_TABLE) {
                $optionKeys[strtolower($record->key())] = $record->key();
            }
            if ($record->replaces > 0) {
                $reserved[$record->table][$record->replaces] ??= $record->key();
            }
        }

        // Records of removed or renamed definitions can be adopted, all others are taken.
        // A dry run leaves the rows of released sites as they are, so they count as free here.
        $own = [];
        $stale = [];
        $removed = [];
        $linked = [];
        $elsewhere = [];
        $released = [];
        $trackedUids = [];
        $tracking = $this->repository->findTracking();
        // Tags are unique regardless of their case, so an option keeps its record when only the case changes.
        $spell = static fn (string $key): string => $optionKeys[strtolower($key)] ?? $key;
        // One row speaks for a definition: a managed one, else one of the same spelling.
        $claims = [];
        foreach ($tracking as $row) {
            $identity = $row['tablename'] . '|' . $row['identity'];
            $key = $spell($identity);
            if ($row['site'] === $site && (
                !isset($claims[$key])
                || ($claims[$key]['source_file'] === '' && ($row['source_file'] !== '' || $identity === $key))
            )) {
                $claims[$key] = $row;
            }
        }
        foreach ($tracking as $row) {
            $isOwn = $row['site'] === $site;
            $table = (string)$row['tablename'];
            $key = $table . '|' . $row['identity'];
            $uid = (int)$row['record_uid'];
            $trackedUids[$table][$uid] = true;
            $isClaim = $isOwn && $claims[$spell($key)]['uid'] === $row['uid'];
            if ($isClaim) {
                $key = $spell($key);
            }
            if ($isClaim && (isset($defined[$key]) || isset($disabled[explode('@', $key)[0]])) && !$this->isReusedByHand($row)) {
                $own[$key] = $row;
                $linked[$table][$uid] = true;
            } elseif ($isOwn && $row['source_file'] !== '') {
                $stale[$table][$uid] = $row;
            } elseif ($row['source_file'] === '') {
                $removed[$table][$uid] = $row;
            } elseif (in_array($row['site'], $releasedSites, true)) {
                $removed[$table][$uid] = $row;
                $released[$table][$uid] = true;
            } else {
                $linked[$table][$uid] = true;
                $elsewhere[$table][$uid] = true;
            }
        }

        $changes = [];
        $errors = [];
        $rows = [];
        $uids = [];
        $trackingUids = [];
        $adopted = [];
        $relinked = [];
        $replaced = [];
        $unresolved = [];
        // Records of this plan and those it hides do not collide, nor do retired ones
        // as long as they are hidden. Records of other sites do.
        $collides = static function (string $table, array $row) use (&$linked, &$stale, $elsewhere, $released, $trackedUids): bool {
            $uid = (int)$row['uid'];

            return (!isset($linked[$table][$uid]) || isset($elsewhere[$table][$uid])) && !isset($stale[$table][$uid]) && !isset($released[$table][$uid])
                && (!$row['hidden'] || !isset($trackedUids[$table][$uid]));
        };
        foreach ($records as $record) {
            $key = $record->key();
            $table = $record->table;
            $parent = $rows[$record->parent] ?? null;
            $tracked = $own[$key] ?? null;
            $current = $tracked === null ? null : $this->repository->findRecord($table, (int)$tracked['record_uid']);
            // The target of "replaces" is left to the definition that names it.
            $isFree = static function (int $uid) use (&$linked, $reserved, $table, $key): bool {
                return !isset($linked[$table][$uid]) && ($reserved[$table][$uid] ?? $key) === $key;
            };

            // A parent that was removed from the database is still known by its tracked uid.
            $parentUid = (int)($parent['uid'] ?? $own[$record->parent]['record_uid'] ?? 0);
            // A retired translation can belong to another option of the same tag.
            if ($tracked !== null && $record->parent !== '' && $record->language > 0 && $tracked['source_file'] === ''
                && (int)($current['l10n_parent'] ?? $tracked['parent_uid']) !== $parentUid
            ) {
                $uid = (int)$tracked['record_uid'];
                $removed[$table][$uid] = $tracked;
                unset($own[$key], $linked[$table][$uid]);
                $tracked = $current = null;
            }

            $syncedParentUid = (int)($tracked['parent_uid'] ?? 0);
            $keepsParent = $syncedParentUid === 0 ? !isset($relinked[$record->parent]) : $syncedParentUid === $parentUid;
            // Another record takes the place of the one the file owns: the one named
            // by "replaces", or what belongs to a parent that changed.
            if ($tracked !== null && (
                ($record->replaces > 0 && (int)($current['uid'] ?? 0) !== $record->replaces)
                || ($parent !== null && $this->isDisplaced($record, $current, $parent, $keepsParent, isset($relinked[$record->parent]), $isFree, $existingOptions))
            )) {
                $changes[] = $this->hide('hidden, replaced', $tracked, '', ['identity' => '']);
                $replaced[$table][(int)$tracked['record_uid']] = $tracked;
                $relinked[$key] = true;
                $tracked = $current = null;
                unset($own[$key]);
            }

            // Restoring a deleted translation next to the one that took its place would leave two.
            if ($parentUid > 0 && $record->language > 0 && ($current['deleted'] ?? 1)) {
                $successors = array_filter(
                    $this->repository->findTranslations($table, $parentUid, $record->language),
                    fn (array $row): bool => $isFree((int)$row['uid']) && (
                        $tracked !== null
                        || !isset($trackedUids[$table][(int)$row['uid']])
                        || (isset($removed[$table][(int)$row['uid']]) && $this->isReusedByHand($removed[$table][(int)$row['uid']]))
                    )
                );
                $deletedUid = $successors === [] ? null : $tracked['record_uid'] ?? $this->findDeletedTranslations($tracking, $site, $record, $parentUid)[0]['record_uid'] ?? null;
                if ($deletedUid !== null) {
                    $message = 'The translation with uid ' . implode(', ', array_column($successors, 'uid')) . ' took the place of the deleted uid ' . $deletedUid . ', delete it to get the managed translation back.';
                    $errors[] = $record->definition->error($message, retryable: true);
                    $unresolved[$key] = true;
                    continue;
                }
                // Only a record that still exists can come back with its uid.
                if ($tracked !== null && $current === null && $this->hasRestorableTranslation($tracking, $site, $record, $parentUid, $isFree)) {
                    $changes[] = $this->hide('', $tracked, '', ['identity' => '']);
                    $tracked = null;
                    unset($own[$key]);
                }
            }

            if ($tracked === null) {
                $current = $this->findAdoptable($record, $parent, $types, $isFree, $collides, $existingOptions);
                if ($current === null && $parentUid > 0 && $record->language > 0) {
                    $deleted = array_filter(
                        $this->findDeletedTranslations($tracking, $site, $record, $parentUid),
                        static fn (array $row): bool => $isFree((int)$row['record_uid'])
                    );
                    $tracked = array_shift($deleted);
                }
                if ($tracked !== null) {
                    $uid = (int)$tracked['record_uid'];
                    $own[$key] = $tracked;
                    $linked[$table][$uid] = true;
                    unset($stale[$table][$uid], $removed[$table][$uid]);
                    $current = $this->repository->findRecord($table, $uid);
                }
            }

            if ($tracked !== null) {
                $trackingUids[$key] = (int)$tracked['uid'];
                // A record of a removed definition that an editor made visible again is taken over anew.
                if ($tracked['source_file'] === '' && $current !== null && !$current['hidden'] && !$current['deleted']) {
                    $adopted[$key] = true;
                }
            } elseif ($current instanceof ConfigurationError) {
                $errors[] = $current;
                $unresolved[$key] = true;
                continue;
            } elseif ($current !== null) {
                $uid = (int)$current['uid'];
                $trackingUids[$key] = (int)($stale[$table][$uid]['uid'] ?? $removed[$table][$uid]['uid'] ?? 0);
                unset($stale[$table][$uid], $removed[$table][$uid]);
                $linked[$table][$uid] = true;
                $adopted[$key] = true;
                $relinked[$key] = true;
            }
            if ($current !== null) {
                $rows[$key] = $current;
                $uids[$key] = (int)$current['uid'];
            }
        }
        $retiredFilters = ($stale[FilterRecords::TABLE] ?? []) + ($removed[FilterRecords::TABLE] ?? []) + ($replaced[FilterRecords::TABLE] ?? []);
        foreach ($own as $key => $row) {
            if ($row['tablename'] === FilterRecords::TABLE && isset($disabled[explode('@', $key)[0]])) {
                $retiredFilters[(int)$row['record_uid']] = $row;
            }
        }
        foreach ($records as $record) {
            $key = $record->key();
            if (isset($unresolved[$key])) {
                continue;
            }
            $conflict = $types[$record->table]->findConflict($record, $rows[$record->parent] ?? null, $rows[$key] ?? null, $collides, $existingOptions);
            if ($conflict instanceof ConfigurationError) {
                $errors[] = $conflict;
            }
        }
        if ($errors !== []) {
            return [[], [], $errors];
        }

        $desired = $this->completeColumns($records, $rows, $uids, $existingOptions);
        foreach ($records as $record) {
            $key = $record->key();
            $changes[] = $this->change(
                $site,
                $record,
                $desired[$key],
                $rows[$key] ?? null,
                isset($adopted[$key]) ? null : $own[$key] ?? null,
                $trackingUids[$key] ?? 0,
                isset($adopted[$key]),
                $uids
            );
        }
        $defined = array_flip(array_map(static fn (ManagedRecord $record): string => $record->key(), $records));
        $plannedLists = [];
        $plannedOptions = [];
        foreach ($records as $record) {
            if ($record->table === FilterRecords::TABLE) {
                $plannedLists[] = [
                    $record,
                    $uids[$record->key()] ?? 0,
                    $uids[$record->parent] ?? 0,
                    $record->language,
                    $desired[$record->key()]['options'],
                ];
            }
            if ($record->table === FilterRecords::OPTION_TABLE && $record->language === 0 && isset($uids[$record->key()])) {
                $plannedOptions[] = [$record, $uids[$record->parent] ?? 0, $uids[$record->key()]];
            }
            $uid = $uids[$record->key()] ?? null;
            if ($uid === null || $record->copiedColumns === []) {
                continue;
            }
            $known = ($linked[$record->table] ?? []) + ($stale[$record->table] ?? []) + ($removed[$record->table] ?? []);
            $copied = array_intersect_key($desired[$record->key()], array_flip($record->copiedColumns));
            foreach ($this->updateOtherTranslations($record->table, $uid, $copied, $known, $uids, $defined) as $change) {
                if (isset($change->columns['options'])) {
                    $plannedLists[] = [
                        $record,
                        $change->recordUid,
                        $uid,
                        (int)substr($change->key, strrpos($change->key, '@') + 1),
                        $change->columns['options'],
                    ];
                }
                $changes[] = $change;
            }
        }

        $optionUids = array_values(array_filter(
            $uids,
            static fn (string $key): bool => str_starts_with($key, FilterRecords::OPTION_TABLE . '|'),
            ARRAY_FILTER_USE_KEY
        ));
        $detachedLists = [];
        foreach ($retiredFilters as $uid => $row) {
            $movedUids = $this->isReusedByHand($row)
                ? array_values(array_diff($optionUids, $this->findOptionsOfParent((int)$uid, $records, $uids)))
                : $optionUids;
            foreach ($this->detachOptions((int)$uid, (string)$row['identity'], $movedUids) as $change) {
                $options = $change->columns['options'];
                assert(is_string($options));
                $detachedLists[$change->recordUid] = $options;
                $changes[] = $change;
            }
        }
        $errors = $this->findSecondOwners($plannedLists, $plannedOptions, $detachedLists, $uids);
        if ($errors !== []) {
            return [[], [], $errors];
        }

        foreach ($own as $key => $row) {
            $definition = $disabled[explode('@', $key)[0]] ?? null;
            if ($definition !== null) {
                $changes[] = $this->hide('disabled', $row, $definition->file->name);
            }
        }
        foreach ($stale as $staleRows) {
            foreach ($staleRows as $row) {
                $changes[] = $this->hide('hidden, definition removed', $row, '');
            }
        }

        return [array_values(array_filter($changes)), $uids, []];
    }

    /**
     * Deleting a filter deletes its options, so an option must not stay in a second one.
     *
     * @param list<array{ManagedRecord, int, int, int, int|string|Reference}> $lists
     * @param list<array{ManagedRecord, int, int}> $options
     * @param array<int, string> $detachedLists
     * @param array<string, int> $uids
     * @return list<ConfigurationError>
     */
    private function findSecondOwners(array $lists, array $options, array $detachedLists, array $uids): array
    {
        $finalLists = [];
        foreach ($detachedLists as $uid => $optionList) {
            $finalLists[$uid] = array_filter(array_map(intval(...), explode(',', $optionList)));
        }
        $resolvedLists = [];
        foreach ($lists as [$record, $filterUid, $parentUid, $language, $optionList]) {
            $entries = array_unique(array_filter($this->resolveList($optionList, $uids)));
            $resolvedLists[] = [$record, $filterUid, $parentUid, $language, $entries];
            if ($filterUid > 0) {
                $finalLists[$filterUid] = $entries;
            }
        }

        $errors = [];
        $plannedOwners = [];
        foreach ($resolvedLists as [$record, $filterUid, $parentUid, $language, $entries]) {
            if ($language === 0) {
                continue;
            }
            foreach ($entries as $uid) {
                foreach ($plannedOwners[$uid] ?? [] as [$ownerUid, $ownerParentUid, $ownerLanguage]) {
                    // Translations of one filter may share an option across languages.
                    if ($parentUid === 0 || $ownerParentUid !== $parentUid || $ownerLanguage === $language) {
                        $message = 'The option ' . $uid . ' would be assigned to the filters with uid ' . $ownerUid . ' and ' . $filterUid . ', keep one of them.';
                        $errors[] = $record->definition->error($message, 'options', true);
                    }
                }
                $plannedOwners[$uid][] = [$filterUid, $parentUid, $language];
                if (!is_int($uid)) {
                    continue;
                }
                foreach ($this->foreignListings($uid, $filterUid, $parentUid, $language, $finalLists) as $otherUid) {
                    $errors[] = $record->definition->error('The option with uid ' . $uid . ' is also assigned to the filter with uid ' . $otherUid . ', remove it there.', 'options', true);
                }
            }
        }
        foreach ($options as [$record, $parentUid, $uid]) {
            foreach ($this->foreignListings($uid, $parentUid, $parentUid, 0, $finalLists) as $otherUid) {
                $errors[] = $record->definition->error('The option with uid ' . $uid . ' is also assigned to the filter with uid ' . $otherUid . ', remove it there.', 'options.' . $record->value('tag'), true);
            }
        }

        return $errors;
    }

    /**
     * @param array<string, int> $uids
     * @return list<int|string> a record still to create has no uid yet and stays listed by its identity
     */
    private function resolveList(int|string|Reference $options, array $uids): array
    {
        if ($options instanceof Reference) {
            return array_map(
                static fn (int|string $entry): int|string => is_int($entry) ? $entry : ($uids[$options->table . '|' . $entry] ?? $entry),
                $options->entries
            );
        }

        return array_map(intval(...), explode(',', (string)$options));
    }

    /**
     * @param array<int, array<int, int|string>> $finalLists
     * @return list<int>
     */
    private function foreignListings(int $uid, int $filterUid, int $parentUid, int $language, array $finalLists): array
    {
        $foreign = [];
        foreach ($this->repository->findRecordsListing(FilterRecords::TABLE, 'options', $uid) as $filter) {
            $otherUid = (int)$filter['uid'];
            if ($otherUid === $filterUid || $otherUid === $parentUid) {
                continue;
            }
            if ($parentUid > 0 && (int)$filter['l10n_parent'] === $parentUid && (int)$filter['sys_language_uid'] !== $language) {
                continue;
            }
            if (isset($finalLists[$otherUid]) && !in_array($uid, $finalLists[$otherUid], true)) {
                continue;
            }
            $foreign[] = $otherUid;
        }

        return $foreign;
    }

    /**
     * @param array<string, mixed>|null $parent
     * @param array<string, RecordType> $types
     * @param \Closure(int): bool $isFree
     * @param \Closure(string, array<string, mixed>): bool $collides
     * @return array<string, mixed>|ConfigurationError|null
     */
    private function findAdoptable(ManagedRecord $record, ?array $parent, array $types, \Closure $isFree, \Closure $collides, FilterOptions $existingOptions): array|ConfigurationError|null
    {
        // Translations are recognised by their default record, everything else by its type.
        if ($record->language <= 0 || $record->parent === '') {
            return $types[$record->table]->findAdoptable($record, $parent, $isFree, $collides, $existingOptions);
        }
        if ($parent === null) {
            return null;
        }
        $candidates = array_values(array_filter(
            $this->repository->findTranslations($record->table, (int)$parent['uid'], $record->language),
            static fn (array $row): bool => $isFree((int)$row['uid'])
        ));
        if (count($candidates) > 1) {
            $uids = implode(', ', array_column($candidates, 'uid'));

            return $record->definition->error('Several translations exist, keep one of the records with uid ' . $uids . '.', retryable: true);
        }

        return $candidates[0] ?? null;
    }

    /**
     * A site had one translation per parent and language, whatever its key was.
     *
     * @param list<array<string, mixed>> $tracking
     * @return list<array<string, mixed>> tracking rows of the translations from a file that were deleted by hand,
     *                                    those still in the database first, then the latest,
     *                                    without those an editor reused
     */
    private function findDeletedTranslations(array $tracking, string $site, ManagedRecord $record, int $parentUid): array
    {
        $restorable = [];
        $gone = [];
        foreach (array_reverse($tracking) as $row) {
            if ($row['site'] !== $site || $row['tablename'] !== $record->table
                || (int)$row['parent_uid'] !== $parentUid || (int)$row['language'] !== $record->language
                || $this->isReusedByHand($row)
            ) {
                continue;
            }
            $translation = $this->repository->findRecord($record->table, (int)$row['record_uid']);
            if ($translation === null) {
                $gone[] = $row;
            } elseif ($translation['deleted']) {
                $restorable[] = $row;
            }
        }

        return [...$restorable, ...$gone];
    }

    /**
     * @param list<array<string, mixed>> $tracking
     * @param \Closure(int): bool $isFree
     */
    private function hasRestorableTranslation(array $tracking, string $site, ManagedRecord $record, int $parentUid, \Closure $isFree): bool
    {
        foreach ($this->findDeletedTranslations($tracking, $site, $record, $parentUid) as $row) {
            $uid = (int)$row['record_uid'];
            if ($isFree($uid) && $this->repository->findRecord($record->table, $uid) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an editor gave a retired translation another default record or language.
     *
     * @param array<string, mixed> $tracked
     */
    private function isReusedByHand(array $tracked): bool
    {
        if ($tracked['source_file'] !== '' || (int)$tracked['language'] <= 0) {
            return false;
        }
        $current = $this->repository->findRecord((string)$tracked['tablename'], (int)$tracked['record_uid']);

        return $current !== null
            && ((int)$current['l10n_parent'] !== (int)$tracked['parent_uid'] || (int)$current['sys_language_uid'] !== (int)$tracked['language']);
    }

    /**
     * Whether a translation or option the file owns no longer fits its parent.
     *
     * @param array<string, mixed>|null $current null if the record was removed from the database
     * @param array<string, mixed> $parent
     * @param bool $keepsParent whether the parent is the record it was at the last synchronisation
     * @param \Closure(int): bool $isFree
     */
    private function isDisplaced(ManagedRecord $record, ?array $current, array $parent, bool $keepsParent, bool $isParentRelinked, \Closure $isFree, FilterOptions $existingOptions): bool
    {
        if ($record->language > 0 && $record->parent !== '') {
            return $isParentRelinked && ($current === null ? !$keepsParent : (int)$current['l10n_parent'] !== (int)$parent['uid']);
        }
        if ($record->parent === '') {
            return false;
        }
        $attached = array_map(intval(...), explode(',', (string)$parent['options']));
        if ($current !== null && in_array((int)$current['uid'], $attached, true)) {
            return false;
        }
        // An option moves along with its definition, unless the filter has one with its tag.
        // Without such a move the other option was added by hand, which is a conflict.
        if ($keepsParent) {
            return false;
        }

        return array_filter(
            $existingOptions->findInFolder((int)$record->value('pid'), 0, $record->value('tag')),
            static fn (array $row): bool => $isFree((int)$row['uid']) && in_array((int)$row['uid'], $attached, true)
        ) !== [];
    }

    /**
     * Adds what depends on the database: uids a list keeps although no file defines
     * them, and the columns translations take over from their default record.
     *
     * @param list<ManagedRecord> $records with parents first
     * @param array<string, array<string, mixed>> $rows existing records
     * @param array<string, int> $uids
     * @return array<string, array<string, int|string|Reference>>
     */
    private function completeColumns(array $records, array $rows, array $uids, FilterOptions $existingOptions): array
    {
        $defined = array_flip(array_map(static fn (ManagedRecord $record): string => $record->key(), $records));
        $managedUids = [];
        foreach ($uids as $key => $uid) {
            $managedUids[explode('|', $key)[0]][] = $uid;
        }

        $desired = [];
        $copiedColumns = [];
        foreach ($records as $record) {
            $key = $record->key();
            $columns = $record->columns;
            $copiedColumns[$key] = $record->copiedColumns;
            if ($record->language > 0 && $record->parent !== '') {
                foreach ($copiedColumns[$record->parent] as $column) {
                    $value = $desired[$record->parent][$column];
                    if ($value instanceof Reference) {
                        $translated = $this->translateList($value, $record->language, $defined);
                        $columns[$column] = isset($rows[$key])
                            ? $this->preserveTranslatedOthers($translated, (string)($rows[$key][$column] ?? ''), $record->language, $uids)
                            : $translated;
                    } else {
                        $columns[$column] = $value;
                    }
                }
            } else {
                foreach ($columns as $column => $value) {
                    if ($value instanceof Reference && $value->keepsOthers && isset($rows[$key])) {
                        $others = array_diff(
                            array_filter(array_map(intval(...), explode(',', (string)$rows[$key][$column]))),
                            $managedUids[$value->table] ?? []
                        );
                        $others = array_intersect($others, array_column($existingOptions->findAllOfFilter($rows[$key]), 'uid'));
                        $columns[$column] = new Reference($value->table, [...$value->entries, ...array_values($others)], true);
                    }
                }
            }
            $desired[$key] = $columns;
        }

        return $desired;
    }

    /**
     * A translated filter lists the translated options: DataHandler deletes
     * originals it finds there.
     *
     * @param array<string, int> $defined records the files define, by table and identity
     */
    private function translateList(Reference $list, int $language, array $defined): Reference
    {
        $entries = [];
        foreach ($list->entries as $entry) {
            if (is_int($entry)) {
                array_push($entries, ...array_map(intval(...), array_column($this->repository->findTranslations($list->table, $entry, $language), 'uid')));
                continue;
            }
            $identity = explode('@', $entry)[0] . '@' . $language;
            if (isset($defined[$list->table . '|' . $identity])) {
                $entries[] = $identity;
            }
        }

        return new Reference($list->table, $entries, $list->keepsOthers);
    }

    /**
     * Options no file manages stay in the list where an editor put them, translated
     * where a translation exists.
     *
     * @param array<string, int> $uids
     */
    private function preserveTranslatedOthers(Reference $list, string $stored, int $language, array $uids): Reference
    {
        $managed = [];
        foreach ($uids as $key => $uid) {
            if (str_starts_with($key, $list->table . '|')) {
                $managed[$uid] = true;
            }
        }
        $entries = $list->entries;
        $present = [];
        foreach ($entries as $entry) {
            $present[is_int($entry) ? $entry : ($uids[$list->table . '|' . $entry] ?? 0)] = true;
        }
        foreach (array_filter(array_map(intval(...), explode(',', $stored))) as $uid) {
            if (isset($managed[$uid])) {
                continue;
            }
            $row = $this->repository->findRecord($list->table, $uid);
            if ($row === null || $row['deleted']) {
                continue;
            }
            $target = $uid;
            if ((int)$row['sys_language_uid'] === 0) {
                $translations = $this->repository->findTranslations($list->table, $uid, $language);
                if ($translations !== []) {
                    $target = (int)$translations[0]['uid'];
                }
            } elseif ((int)$row['sys_language_uid'] !== $language) {
                continue;
            }
            if (!isset($present[$target])) {
                $entries[] = $target;
                $present[$target] = true;
            }
        }

        return new Reference($list->table, $entries, $list->keepsOthers);
    }

    /**
     * @param array<string, int|string|Reference> $columns
     * @param array<string, mixed>|null $current
     * @param array<string, mixed>|null $tracked tracking row that already links the record
     * @param array<string, int> $uids
     * @return Change|null null if record and tracking row are up to date
     */
    private function change(string $site, ManagedRecord $record, array $columns, ?array $current, ?array $tracked, int $trackingUid, bool $isAdopted, array $uids): ?Change
    {
        $tracking = [
            'site' => $site,
            'identity' => $record->identity,
            'parent_uid' => $record->parentUid(),
            'language' => $record->language,
            'source_file' => $record->definition->file->name,
            'file_hash' => (string)hash_file('sha256', $record->definition->file->path),
        ];
        $pageIds = [(int)$record->value('pid')];
        $isOption = $record->table === FilterRecords::OPTION_TABLE;
        if ($current === null) {
            return new Change($tracked === null ? 'created' : 'repaired', $record->table, $record->key(), 0, [...$record->initialColumns, ...$columns], $tracking, $trackingUid, $pageIds, $columns, $isOption);
        }

        $uid = (int)$current['uid'];
        $resolved = Reference::resolveColumns($columns, $uids);
        $recordHash = $resolved === null ? '' : Change::recordHash($columns, $uids);
        if ($resolved === null || Change::hash($current, $resolved) !== Change::hash($resolved, $resolved)) {
            $action = 'updated';
            if ($isAdopted) {
                $action = 'adopted with changes';
            } elseif ($tracked !== null && $tracked['source_file'] !== '') {
                // A record to create is referenced: only the file tells an edit from a repair.
                $isUnchanged = $resolved === null ? $tracked['file_hash'] === $tracking['file_hash'] : $tracked['record_hash'] === $recordHash;
                $action = $isUnchanged ? 'repaired' : 'updated';
            }
            $pageIds[] = (int)$current['pid'];

            return new Change($action, $record->table, $record->key(), $uid, $columns, $tracking, $trackingUid, $pageIds, $columns, $isOption && $this->changesIndex($current, $record));
        }

        if ($tracked !== null) {
            $expected = Reference::resolveColumns([...$tracking, 'record_hash' => $recordHash, 'payload' => (string)json_encode(array_keys($columns))], $uids);
            if ($expected !== null && array_filter($expected, static fn (int|string $value, string $column): bool => (string)$tracked[$column] !== (string)$value, ARRAY_FILTER_USE_BOTH) === []) {
                return null;
            }
        }

        return new Change($isAdopted ? 'adopted' : '', $record->table, $record->key(), $uid, [], $tracking, $trackingUid, managedColumns: $columns);
    }

    /**
     * @param array<string, mixed> $current
     */
    private function changesIndex(array $current, ManagedRecord $record): bool
    {
        foreach (self::INDEXED_COLUMNS as $column) {
            if ((string)$current[$column] !== $record->value($column)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Translations no file defines follow their default record in the columns that
     * are not translated, as DataHandler does it.
     *
     * @param array<string, int|string|Reference> $copied
     * @param array<int, mixed> $known uids of records the files own or owned
     * @param array<string, int> $uids
     * @param array<string, int> $defined records the files define, by table and identity
     * @return list<Change>
     */
    private function updateOtherTranslations(string $table, int $parentUid, array $copied, array $known, array $uids, array $defined): array
    {
        $changes = [];
        foreach ($this->repository->findTranslations($table, $parentUid) as $row) {
            $uid = (int)$row['uid'];
            if (isset($known[$uid])) {
                continue;
            }
            $columns = [];
            foreach ($copied as $column => $value) {
                if ($value instanceof Reference) {
                    $language = (int)$row['sys_language_uid'];
                    $translated = $this->translateList($value, $language, $defined);
                    $columns[$column] = $this->preserveTranslatedOthers($translated, (string)($row[$column] ?? ''), $language, $uids);
                } else {
                    $columns[$column] = $value;
                }
            }
            $resolved = Reference::resolveColumns($columns, $uids);
            if ($resolved !== null && Change::hash($row, $resolved) === Change::hash($resolved, $resolved)) {
                continue;
            }
            $key = $table . '|' . $parentUid . '@' . $row['sys_language_uid'];
            $affectsIndex = $table === FilterRecords::OPTION_TABLE && $resolved !== null && array_filter(
                array_intersect(self::INDEXED_COLUMNS, array_keys($resolved)),
                static fn (string $column): bool => (string)$row[$column] !== (string)$resolved[$column]
            ) !== [];
            $pageIds = [(int)$row['pid'], (int)($copied['pid'] ?? $row['pid'])];
            $changes[] = new Change('updated translation', $table, $key, $uid, $columns, [], 0, $pageIds, affectsIndex: $affectsIndex);
        }

        return $changes;
    }

    /**
     * Translations of one filter may share its options.
     *
     * @param list<ManagedRecord> $records with parents first
     * @param array<string, int> $uids
     * @return list<int> options the files define for the default record of a translated filter, with their translations
     */
    private function findOptionsOfParent(int $translationUid, array $records, array $uids): array
    {
        $parentUid = (int)($this->repository->findRecord(FilterRecords::TABLE, $translationUid)['l10n_parent'] ?? 0);
        $options = [];
        foreach ($records as $record) {
            if ($record->table === FilterRecords::OPTION_TABLE
                && (isset($options[$record->parent]) || ($parentUid > 0 && ($uids[$record->parent] ?? 0) === $parentUid && str_starts_with($record->parent, FilterRecords::TABLE . '|')))
            ) {
                $options[$record->key()] = $uids[$record->key()] ?? 0;
            }
        }

        return array_values($options);
    }

    /**
     * Options that moved to another filter must leave the retired one: deleting it
     * in the backend would delete the options it lists.
     *
     * @param list<int> $movedUids options the files define elsewhere
     * @return list<Change>
     */
    private function detachOptions(int $filterUid, string $identity, array $movedUids): array
    {
        $table = FilterRecords::TABLE;
        $filter = $this->repository->findRecord($table, $filterUid);
        $rows = array_filter([$filter, ...$this->repository->findTranslations($table, $filterUid)]);
        $changes = [];
        foreach ($rows as $row) {
            $listed = array_values(array_filter(array_map(intval(...), explode(',', (string)$row['options']))));
            $remaining = array_diff($listed, $movedUids);
            if (count($remaining) < count($listed)) {
                $changes[] = new Change('detached moved options', $table, $table . '|' . $identity, (int)$row['uid'], ['options' => implode(',', $remaining)], [], 0, [(int)$row['pid']]);
            }
        }

        return $changes;
    }

    /**
     * Records are never deleted: editors decide what happens to a hidden one.
     *
     * @param array<string, mixed> $row tracking row of the record
     * @param string $sourceFile file that disables the record, empty if the definition is gone
     * @param array<string, string> $tracking further columns of the tracking row
     */
    private function hide(string $action, array $row, string $sourceFile, array $tracking = []): ?Change
    {
        $table = (string)$row['tablename'];
        $current = $this->repository->findRecord($table, (int)$row['record_uid']);
        $isVisible = $current !== null && !$current['hidden'] && !$current['deleted'];
        if (!$isVisible && $row['source_file'] === $sourceFile && (string)$row['record_hash'] === '' && $tracking === []) {
            return null;
        }

        return new Change(
            $isVisible || $sourceFile === '' ? $action : '',
            $table,
            $table . '|' . $row['identity'],
            (int)$row['record_uid'],
            $isVisible ? ['hidden' => 1] : [],
            ['source_file' => $sourceFile, 'record_hash' => '', ...$tracking],
            (int)$row['uid'],
            $isVisible ? [(int)$current['pid']] : [],
            affectsIndex: $isVisible && $table === FilterRecords::OPTION_TABLE,
        );
    }
}
