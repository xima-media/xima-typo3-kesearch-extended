<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

/**
 * Brings the records in line with the files, site by site. A site with an error
 * is not written at all, so it keeps its last valid state.
 */
final readonly class ConfigurationSynchronizer
{
    public function __construct(
        private ConfigurationFiles $files,
        private ConfigurationReader $reader,
        private SynonymRecords $synonymRecords,
        private ManagedRecordRepository $repository,
        private SiteFinder $siteFinder,
        private FeatureSettings $featureSettings,
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @return list<SiteResult>
     */
    public function synchronize(bool $dryRun = false): array
    {
        $sites = $this->siteFinder->getAllSites();
        $filesBySite = [];
        $sitesByStoragePid = [];
        foreach ($sites as $identifier => $site) {
            $files = $this->files->findForSite($site);
            if ($files !== []) {
                $filesBySite[$identifier] = $files;
                $sitesByStoragePid[$this->featureSettings->getStoragePid($site)][] = (string)$identifier;
            }
        }

        $results = [];
        $trackedSites = $this->repository->findTrackedSites();
        // Sites without files come first: their records are free to adopt, for
        // example by a site that was renamed or took over the files.
        $releasedSites = array_values(array_filter(
            $trackedSites,
            fn (string $identifier): bool => !isset($filesBySite[$identifier])
                && (isset($sites[$identifier]) || !$this->files->hasSiteConfiguration($identifier))
        ));
        foreach ($releasedSites as $identifier) {
            $results[] = $this->synchronizeSite($identifier, null, [], [], $releasedSites, $dryRun);
        }
        foreach ($filesBySite as $identifier => $files) {
            $site = $sites[$identifier];
            $sharingSites = $sitesByStoragePid[$this->featureSettings->getStoragePid($site)];
            $results[] = $this->synchronizeSite((string)$identifier, $site, $files, $sharingSites, $releasedSites, $dryRun);
        }

        return $results;
    }

    /**
     * @param Site|null $site null for a site without files
     * @param list<ConfigurationFile> $files
     * @param list<string> $sharingSites sites with files that use the storage folder of this site
     * @param list<string> $releasedSites sites whose records are free to adopt
     */
    private function synchronizeSite(string $identifier, ?Site $site, array $files, array $sharingSites, array $releasedSites, bool $dryRun): SiteResult
    {
        $warnings = [];
        try {
            $records = [];
            $disabled = [];
            if ($site instanceof Site) {
                [$definitions, $errors] = $this->reader->read($files);
                $storagePid = $this->featureSettings->getStoragePid($site);
                array_push($errors, ...$this->validateStoragePid($identifier, $storagePid, $sharingSites));
                [$records, $recordErrors, $warnings] = $this->synonymRecords->build($definitions, $site, $storagePid);
                array_push($errors, ...$recordErrors);
                if ($errors !== []) {
                    return new SiteResult($identifier, [], $errors, $warnings);
                }
                foreach ($definitions as $definition) {
                    if ($definition->isDisabled()) {
                        $disabled[$definition->key] = $definition;
                    }
                }
            }

            [$changes, $errors] = $this->plan($identifier, $records, $disabled, $releasedSites);
            if ($errors !== []) {
                return new SiteResult($identifier, [], $errors, $warnings);
            }
            if (!$dryRun) {
                $this->repository->apply($changes);
            }

            return new SiteResult($identifier, $changes, [], $warnings);
        } catch (\Throwable $exception) {
            // Typically the database schema is not updated yet during a deployment.
            return new SiteResult($identifier, [], [new ConfigurationError('', 'site ' . $identifier, $exception->getMessage(), true)], $warnings);
        }
    }

    /**
     * @param list<string> $sharingSites
     * @return list<ConfigurationError>
     */
    private function validateStoragePid(string $identifier, int $storagePid, array $sharingSites): array
    {
        $setting = FeatureSettings::STORAGE_PID;
        $path = 'site ' . $identifier;
        if ($storagePid <= 0) {
            return [new ConfigurationError('', $path, 'The site has configuration files but no site setting ' . $setting . '.')];
        }
        if (count($sharingSites) > 1) {
            return [new ConfigurationError('', $path, 'The sites ' . implode(', ', $sharingSites) . ' share the storage folder ' . $storagePid . '.')];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $pages = $queryBuilder
            ->count('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($storagePid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', 0),
            )
            ->executeQuery()
            ->fetchOne();

        return (int)$pages === 1 ? [] : [new ConfigurationError('', $path, $setting . ': page ' . $storagePid . ' does not exist.', true)];
    }

    /**
     * @param list<ManagedRecord> $records
     * @param array<array-key, Definition> $disabled by key
     * @param list<string> $releasedSites
     * @return array{list<Change>, list<ConfigurationError>}
     */
    private function plan(string $site, array $records, array $disabled, array $releasedSites): array
    {
        $defined = [];
        foreach ($records as $record) {
            $defined[$record->identity()] = true;
        }

        // Records of removed or renamed definitions can be adopted, all others are taken.
        // A dry run leaves the rows of released sites as they are, so they count as free here.
        $own = [];
        $stale = [];
        $removed = [];
        $linked = [];
        foreach ($this->repository->findTracking() as $row) {
            $isOwn = $row['site'] === $site;
            $identity = (string)$row['identity'];
            $uid = (int)$row['record_uid'];
            if ($isOwn && (isset($defined[$identity]) || isset($disabled[$this->keyOf($identity)]))) {
                $own[$identity] = $row;
                $linked[$uid] = true;
            } elseif ($isOwn && $row['source_file'] !== '') {
                $stale[$uid] = $row;
            } elseif ($row['source_file'] === '' || in_array($row['site'], $releasedSites, true)) {
                $removed[$uid] = $row;
            } else {
                $linked[$uid] = true;
            }
        }

        $changes = [];
        $errors = [];
        foreach ($records as $record) {
            $row = $own[$record->identity()] ?? null;
            if ($row !== null) {
                $changes[] = $this->update($site, $record, $row);
                continue;
            }

            $candidates = array_values(array_filter(
                $this->repository->findRecords((int)$record->columns['pid'], $record->language),
                fn (array $candidate): bool => !isset($linked[(int)$candidate['uid']]) && $this->synonymRecords->isSameGroup($candidate, $record)
            ));
            if (count($candidates) > 1) {
                $uids = implode(', ', array_column($candidates, 'uid'));
                $errors[] = $record->definition->error('Several groups have these terms, keep one of the records with uid ' . $uids . '.', retryable: true);
                continue;
            }
            if ($candidates === []) {
                $changes[] = new Change('created', $record->identity(), 0, $record->columns, $this->tracking($site, $record), 0, [(int)$record->columns['pid']]);
                continue;
            }

            $uid = (int)$candidates[0]['uid'];
            $trackingUid = (int)($stale[$uid]['uid'] ?? $removed[$uid]['uid'] ?? 0);
            unset($stale[$uid]);
            $linked[$uid] = true;
            $differs = $this->hash($candidates[0], $record) !== $this->hash($record->columns, $record);
            $changes[] = new Change(
                $differs ? 'adopted with changes' : 'adopted',
                $record->identity(),
                $uid,
                $differs ? $record->columns : [],
                $this->tracking($site, $record),
                $trackingUid,
                [(int)$record->columns['pid']]
            );
        }

        foreach ($own as $identity => $row) {
            $definition = $disabled[$this->keyOf($identity)] ?? null;
            if ($definition !== null) {
                $changes[] = $this->hide('disabled', $row, $definition->file->name);
            }
        }
        foreach ($stale as $row) {
            $changes[] = $this->hide('hidden, definition removed', $row, '');
        }

        return [array_values(array_filter($changes)), $errors];
    }

    private function keyOf(string $identity): string
    {
        return explode('@', $identity)[0];
    }

    /**
     * @param array<string, mixed> $row tracking row of the record
     * @return Change|null null if record and tracking row are up to date
     */
    private function update(string $site, ManagedRecord $record, array $row): ?Change
    {
        $tracking = $this->tracking($site, $record);
        $current = $this->repository->findRecord((int)$row['record_uid']);
        $pageIds = [(int)$record->columns['pid']];
        if ($current === null) {
            return new Change('repaired', $record->identity(), 0, $record->columns, $tracking, (int)$row['uid'], $pageIds);
        }

        if ($this->hash($current, $record) !== $tracking['record_hash']) {
            $isDrift = $row['record_hash'] === $tracking['record_hash'] && $row['source_file'] !== '';
            $pageIds[] = (int)$current['pid'];

            return new Change($isDrift ? 'repaired' : 'updated', $record->identity(), (int)$current['uid'], $record->columns, $tracking, (int)$row['uid'], $pageIds);
        }

        foreach ($tracking as $column => $value) {
            if ((string)$row[$column] !== (string)$value) {
                return new Change('', $record->identity(), (int)$current['uid'], [], $tracking, (int)$row['uid']);
            }
        }

        return null;
    }

    /**
     * Records are never deleted: editors decide what happens to a hidden one.
     *
     * @param array<string, mixed> $row tracking row of the record
     * @param string $sourceFile file that disables the record, empty if the definition is gone
     */
    private function hide(string $action, array $row, string $sourceFile): ?Change
    {
        $current = $this->repository->findRecord((int)$row['record_uid']);
        $isVisible = $current !== null && !$current['hidden'] && !$current['deleted'];
        if (!$isVisible && $row['source_file'] === $sourceFile) {
            return null;
        }

        return new Change(
            $isVisible || $sourceFile === '' ? $action : '',
            (string)$row['identity'],
            (int)$row['record_uid'],
            $isVisible ? ['hidden' => 1] : [],
            ['source_file' => $sourceFile],
            (int)$row['uid'],
            $isVisible ? [(int)$current['pid']] : []
        );
    }

    /**
     * @return array<string, int|string>
     */
    private function tracking(string $site, ManagedRecord $record): array
    {
        return [
            'site' => $site,
            'identity' => $record->identity(),
            'language' => $record->language,
            'source_file' => $record->definition->file->name,
            'file_hash' => (string)hash_file('sha256', $record->definition->file->path),
            'record_hash' => $this->hash($record->columns, $record),
        ];
    }

    /**
     * Hash of the columns the file manages.
     *
     * @param array<string, mixed> $row
     */
    private function hash(array $row, ManagedRecord $record): string
    {
        $values = array_map(static fn (string $column): string => (string)$row[$column], array_keys($record->columns));

        return hash('sha256', (string)json_encode($values));
    }
}
