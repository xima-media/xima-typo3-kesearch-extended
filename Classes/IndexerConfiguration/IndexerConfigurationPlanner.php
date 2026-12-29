<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\IndexerConfiguration;

use Tpwd\KeSearch\IndexerConfiguration\IndexerConfigurationNormalizer;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Change;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationError;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Reference;

/**
 * Indexer configurations of the files live in their tracking row, so a broken
 * file cannot remove one from an indexing run. A record created by hand that
 * indexes the same is hidden and linked instead of running twice.
 */
final readonly class IndexerConfigurationPlanner
{
    private const SCOPE = ['startingpoints_recursive', 'single_pages', 'sysfolder', 'directories', 'fal_storage'];

    private const IGNORED = ['uid', 'pid', 'tstamp', 'crdate', 'deleted', 'hidden', 'title'];

    private const UID_LISTS = [
        'startingpoints_recursive', 'single_pages', 'sysfolder', 'index_news_category_selection', 'index_extnews_category_selection',
    ];

    public function __construct(
        private ManagedRecordRepository $repository,
        private IndexerConfigurationNormalizer $normalizer,
    ) {
    }

    /**
     * @param array<string, IndexerDefinition> $indexers by key
     * @param array<string, Definition> $disabled by key
     * @param list<string> $releasedSites sites whose records are free to adopt
     * @param array<string, int> $uids uids of the existing records by table and identity
     * @return array{list<Change>, list<ConfigurationError>}
     */
    public function plan(string $site, int $storagePid, array $indexers, array $disabled, array $releasedSites, array $uids): array
    {
        $own = [];
        $linked = [];
        $free = [];
        foreach ($this->repository->findTracking(IndexerDefinitions::TABLE) as $row) {
            $key = (string)$row['identity'];
            $uid = (int)$row['record_uid'];
            if ($row['site'] === $site) {
                $own[$key] = $row;
            }
            $isRetired = (string)$row['payload'] === '' || in_array($row['site'], $releasedSites, true)
                || ($row['site'] === $site && !isset($indexers[$key]));
            if (!$isRetired) {
                $linked[$uid] = true;
            } elseif ($uid > 0) {
                $free[$uid] = $row;
            }
        }

        $records = [];
        foreach ($this->repository->findIndexerConfigurations() as $record) {
            $records[(int)$record['uid']] = $record;
        }
        $targets = [];
        $errors = [];
        $current = [];
        foreach ($indexers as $key => $indexer) {
            $record = $records[(int)($own[$key]['record_uid'] ?? 0)] ?? null;
            // A record moved to another folder belongs to whoever moved it.
            if ($record !== null && (string)$record['storagepid'] === (string)$storagePid) {
                $current[$key] = $record;
            }
        }
        // Named records first, so that the order of the definitions does not matter.
        $claimed = [];
        foreach ($indexers as $key => $indexer) {
            if ($indexer->replaces === 0) {
                continue;
            }
            $target = $records[$indexer->replaces] ?? null;
            $isKept = (int)($current[$key]['uid'] ?? 0) === $indexer->replaces && (string)$own[$key]['payload'] !== '';
            if (isset($claimed[$indexer->replaces])
                || (!$isKept && ($target === null || isset($linked[$indexer->replaces]) || (string)$target['storagepid'] !== (string)$storagePid))
            ) {
                $errors[] = $indexer->definition->error('There is no indexer configuration with uid ' . $indexer->replaces . ' for the storage folder that no file owns.', 'replaces', true);
                continue;
            }
            $targets[$key] = $indexer->replaces;
            $claimed[$indexer->replaces] = $linked[$indexer->replaces] = true;
        }
        // Definitions that are in use keep their link before returning ones.
        uksort($current, static fn (int|string $a, int|string $b): int => ((string)$own[$a]['payload'] === '') <=> ((string)$own[$b]['payload'] === ''));
        foreach ($current as $key => $record) {
            $uid = (int)$record['uid'];
            if ($indexers[$key]->replaces === 0 && !isset($claimed[$uid]) && ((string)$own[$key]['payload'] !== '' || $record['hidden'])) {
                $targets[$key] = $uid;
                $claimed[$uid] = $linked[$uid] = true;
            }
        }

        $visible = array_filter(
            $records,
            static fn (array $record): bool => !$record['hidden'] && (string)$record['storagepid'] === (string)$storagePid
        );
        $expected = [];
        foreach ($indexers as $key => $indexer) {
            $expected[$key] = $this->normalize($indexer, $uids);
            if (isset($targets[$key]) || $indexer->replaces > 0) {
                continue;
            }
            $candidates = array_keys(array_filter(
                array_diff_key($visible, $linked),
                fn (array $record): bool => $this->isSameConfiguration($record, $expected[$key], $indexer->configuration)
            ));
            if (count($candidates) > 1) {
                $errors[] = $indexer->definition->error('Several indexer configurations are the same, choose one of the uids ' . implode(', ', $candidates) . ' with "replaces".', retryable: true);
            } elseif ($candidates !== []) {
                $targets[$key] = $candidates[0];
                $linked[$candidates[0]] = true;
            }
        }
        foreach ($indexers as $key => $indexer) {
            $duplicates = array_keys(array_filter(
                // Only these get hidden, whoever else links them.
                array_diff_key($visible, array_flip($targets)),
                fn (array $record): bool => $this->isSameScope($record, $expected[$key])
            ));
            if ($duplicates !== []) {
                $errors[] = $indexer->definition->error('The indexer configuration with uid ' . implode(', ', $duplicates) . ' indexes the same, name it with "replaces" or remove it.', retryable: true);
            }
        }
        if ($errors !== []) {
            return [[], $errors];
        }

        $changes = [];
        $reused = [];
        foreach ($indexers as $key => $indexer) {
            $uid = $targets[$key] ?? 0;
            $tracked = $own[$key] ?? $free[$uid] ?? null;
            // The row of a returning definition is not available to another one.
            if ($tracked !== null && !isset($own[$key]) && $tracked['site'] === $site && isset($indexers[$tracked['identity']])) {
                $tracked = null;
            }
            $reused[(int)($tracked['uid'] ?? 0)] = true;
            $changes[] = $this->change($site, (string)$key, $indexer, $records[$uid] ?? null, $tracked, $uids);
        }
        foreach ($own as $key => $row) {
            // A renamed definition may have taken the tracking row along.
            if (!isset($indexers[$key]) && !isset($reused[(int)$row['uid']])) {
                $definition = $disabled[$key] ?? null;
                $changes[] = $this->retire($row, $definition === null ? '' : $definition->file->name);
            }
        }

        return [array_values(array_filter($changes)), []];
    }

    /**
     * @param array<string, mixed>|null $record the record the file takes the place of
     * @param array<string, mixed>|null $tracked
     * @param array<string, int> $uids
     */
    private function change(string $site, string $key, IndexerDefinition $indexer, ?array $record, ?array $tracked, array $uids): ?Change
    {
        $tracking = [
            'site' => $site,
            'identity' => $key,
            'language' => 0,
            'source_file' => $indexer->definition->file->name,
            'file_hash' => (string)hash_file('sha256', $indexer->definition->file->path),
        ];
        $uid = (int)($record['uid'] ?? 0);
        $isNewLink = $uid > 0 && (int)($tracked['record_uid'] ?? 0) !== $uid;
        $isActive = $tracked !== null && $tracked['identity'] === $key && $tracked['site'] === $site && (string)$tracked['payload'] !== '';
        $resolved = Reference::resolveColumns($indexer->configuration, $uids);
        $isUpdated = !$isActive || $resolved === null || json_encode($resolved, JSON_PRESERVE_ZERO_FRACTION) !== $tracked['payload'];
        // Earlier than the end of the protection, so that an edit in the same second counts as later.
        $hide = $record !== null && !$record['hidden'] ? ['hidden' => 1, 'tstamp' => time() - 1] : [];

        $action = match (true) {
            $isNewLink, !$isActive && $hide !== [] => 'adopted',
            !$isActive => 'created',
            $isUpdated => 'updated',
            $hide !== [] => 'repaired',
            default => '',
        };
        $unprotectedFolders = $this->unprotectedFolders($record, $tracked, $indexer->configuration);
        if ($action === '' && $unprotectedFolders === [] && (int)($tracked['record_uid'] ?? 0) === $uid && array_intersect_assoc($tracking, array_map(strval(...), $tracked)) == $tracking) {
            return null;
        }

        return new Change(
            $action,
            IndexerDefinitions::TABLE,
            IndexerDefinitions::TABLE . '|' . $key,
            $uid,
            $hide,
            $tracking,
            (int)($tracked['uid'] ?? 0),
            $hide === [] ? [] : [(int)($record['pid'] ?? 0)],
            affectsIndex: $isUpdated || $hide !== [],
            payload: $indexer->configuration,
            unprotectedFolders: $unprotectedFolders,
        );
    }

    /**
     * A record hidden for the file stays hidden: an editor decides about it.
     *
     * @param array<string, mixed> $row tracking row
     * @param string $sourceFile file that disables the configuration, empty if the definition is gone
     */
    private function retire(array $row, string $sourceFile): ?Change
    {
        if ((string)$row['source_file'] === $sourceFile && (string)$row['payload'] === '') {
            return null;
        }

        return new Change(
            $sourceFile === '' ? 'removed' : 'disabled',
            IndexerDefinitions::TABLE,
            IndexerDefinitions::TABLE . '|' . $row['identity'],
            (int)$row['record_uid'],
            [],
            ['source_file' => $sourceFile, 'payload' => ''],
            (int)$row['uid'],
            affectsIndex: (string)$row['payload'] !== '',
            unprotectedFolders: $this->unprotectedFolders(null, $row, []),
        );
    }

    /**
     * A linked record changed since the last synchronisation may have been
     * visible and indexed in between, also if it is hidden or deleted again.
     *
     * @param array<string, mixed>|null $record the record the file takes the place of
     * @param array<string, mixed>|null $tracked
     * @return list<array<string, mixed>> records that may have been indexed and no longer are
     */
    private function findRecordsIndexedMeanwhile(?array $record, ?array $tracked): array
    {
        $linkedUid = (int)($tracked['record_uid'] ?? 0);
        $isLinked = $record !== null && (int)$record['uid'] === $linkedUid;
        $records = $record !== null && (!$isLinked || !$record['hidden']) ? [$record] : [];
        if ($tracked !== null && $linkedUid > 0) {
            $linked = $isLinked ? $record : $this->repository->findRecord(IndexerDefinitions::TABLE, $linkedUid);
            if ($linked !== null && ($linked['hidden'] || $linked['deleted']) && (int)$linked['tstamp'] >= (int)$tracked['tstamp']) {
                $records[] = $linked;
            }
        }

        return $records;
    }

    /**
     * @param array<string, mixed>|null $record the record the file takes the place of
     * @param array<string, mixed>|null $tracked
     * @param array<string, mixed> $configuration what replaces both, empty if nothing does
     * @return list<int> folders whose page rows may hold protected content the new configuration no longer marks
     */
    private function unprotectedFolders(?array $record, ?array $tracked, array $configuration): array
    {
        $payload = (array)json_decode((string)($tracked['payload'] ?? ''), true);
        $folders = [];
        foreach ([$payload, ...$this->findRecordsIndexedMeanwhile($record, $tracked)] as $former) {
            $isStillProtected = $this->isProtecting($configuration)
                && (int)$configuration['storagepid'] === (int)($former['storagepid'] ?? 0);
            if ($this->isProtecting($former) && !$isStillProtected) {
                $folders[] = (int)$former['storagepid'];
            }
        }

        return array_values(array_unique($folders));
    }

    /**
     * @param array<mixed> $configuration
     */
    private function isProtecting(array $configuration): bool
    {
        return ($configuration['type'] ?? '') === 'page'
            && in_array($configuration['index_content_with_restrictions'] ?? '', [true, 'yes'], true);
    }

    /**
     * @param array<string, int> $uids
     * @return array<string, mixed> the configuration with all columns, as the indexers get it
     */
    public function normalize(IndexerDefinition $indexer, array $uids): array
    {
        $configuration = $indexer->configuration;
        // An option that does not exist yet cannot be referenced by any record.
        if (($configuration['filteroption'] ?? null) instanceof Reference) {
            $configuration['filteroption'] = (int)($configuration['filteroption']->resolve($uids) ?? -1);
        }

        return (array)$this->normalizer->normalize($configuration, $indexer->definition->file->name);
    }

    /**
     * A field the file omits also matches a column nothing was ever stored in.
     *
     * @param array<string, mixed> $record
     * @param array<string, mixed> $expected
     * @param array<string, mixed> $configuration as written in the file
     */
    public function isSameConfiguration(array $record, array $expected, array $configuration): bool
    {
        $columns = $GLOBALS['TCA'][IndexerDefinitions::TABLE]['columns'];
        if (($record['type'] ?? '') === 'news' && (int)$record['index_news_category_mode'] === 2) {
            $categories = implode(',', $this->repository->findSelectedCategories((int)$record['uid']));
            $record['index_news_category_selection'] = $record['index_extnews_category_selection'] = $categories;
        }
        // An option without a column has nothing to compare with.
        if (array_diff_key($configuration, $record, ['identifier' => true, 'category_selection' => true]) !== []) {
            return false;
        }
        foreach (array_diff(array_keys($record), self::IGNORED) as $column) {
            if (!isset($columns[$column]) && !array_key_exists($column, $expected)) {
                continue;
            }
            $value = (string)$record[$column];
            $isOmitted = !array_key_exists($column, $configuration);
            $default = $expected[$column] ?? $columns[$column]['config']['default'] ?? '';
            // Number columns hold "0" without anyone storing it. For the columns of
            // other extensions that only holds while they have no default.
            $isUnsetZero = $value === '0'
                && !in_array($columns[$column]['config']['type'] ?? '', ['input', 'text'], true)
                && (array_key_exists($column, $expected) || (string)$default === '');
            if ($isOmitted && ($value === '' || $isUnsetZero)) {
                continue;
            }
            if ($this->comparable($column, $value) !== $this->comparable($column, (string)$default)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $expected
     */
    private function isSameScope(array $record, array $expected): bool
    {
        if ($record['type'] !== ($expected['type'] ?? '')) {
            return false;
        }
        foreach (self::SCOPE as $column) {
            if ($this->comparable($column, (string)$record[$column]) !== $this->comparable($column, (string)($expected[$column] ?? ''))) {
                return false;
            }
        }

        return true;
    }

    private function comparable(string $column, string $value): string
    {
        $value = trim(str_replace("\r\n", "\n", $value));
        if (in_array($column, self::UID_LISTS, true) || $column === 'directories') {
            $entries = array_filter(array_map(trim(...), explode($column === 'directories' ? "\n" : ',', $value)), static fn (string $entry): bool => $entry !== '' && $entry !== '0');
            sort($entries);

            return implode(',', $entries);
        }
        if ($column === 'fal_storage') {
            return (string)(int)$value;
        }

        $isNumber = ($GLOBALS['TCA'][IndexerDefinitions::TABLE]['columns'][$column]['config']['type'] ?? '') === 'number';

        return $isNumber && is_numeric($value) ? (string)(float)$value : $value;
    }
}
