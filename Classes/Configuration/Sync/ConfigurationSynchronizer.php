<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerConfigurationPlanner;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerLock;
use Xima\XimaTypo3KesearchExtended\Ranking\PageRankingPlanner;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtection;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtectionRegistry;

/**
 * Brings the records in line with the files, site by site. A site with an error
 * is not written at all, so it keeps its last valid state.
 */
final readonly class ConfigurationSynchronizer
{
    private const INDEXER_IS_RUNNING = 'The protection of page content cannot end while the indexer is running, try again afterwards.';

    public function __construct(
        private ConfigurationFiles $files,
        private ConfigurationReader $reader,
        private SynonymRecords $synonymRecords,
        private FilterRecords $filterRecords,
        private ChangePlanner $planner,
        private IndexerDefinitions $indexerDefinitions,
        private IndexerConfigurationPlanner $indexerPlanner,
        private IndexerLock $indexerLock,
        private PageRankingPlanner $rankingPlanner,
        private ManagedRecordRepository $repository,
        private SiteFinder $siteFinder,
        private FeatureSettings $featureSettings,
        private PageProtection $pageProtection,
        private PageProtectionRegistry $pageProtectionRegistry,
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

        $results = $this->endUnusedProtection($dryRun);
        $trackedSites = $this->repository->findTrackedSites();
        // Sites without files come first: their records are free to adopt, for
        // example by a site that was renamed or took over the files.
        $releasedSites = array_values(array_filter(
            $trackedSites,
            fn (string $identifier): bool => !isset($filesBySite[$identifier])
                && (isset($sites[$identifier]) || !$this->files->hasSiteConfiguration($identifier))
        ));
        // A release that fails leaves its site the owner of what it has.
        $releasableSites = [];
        foreach ($releasedSites as $identifier) {
            $result = $this->synchronizeSite($identifier, null, [], [], $releasedSites, $dryRun);
            if ($result->errors === []) {
                $releasableSites[] = $identifier;
            }
            $results[] = $result;
        }
        $pageOwners = [];
        $siteResults = [];
        $pending = array_keys($filesBySite);
        // A site can fail on a page that a later one gives up, so it is tried again,
        // for as long as a pass frees a page. Every such pass lets a site succeed.
        while ($pending !== []) {
            $hasGivenUpPage = false;
            foreach ($pending as $identifier) {
                $site = $sites[$identifier];
                $sharingSites = $sitesByStoragePid[$this->featureSettings->getStoragePid($site)];
                $result = $this->synchronizeSite((string)$identifier, $site, $filesBySite[$identifier], $sharingSites, $releasableSites, $dryRun, $pageOwners);
                foreach ($result->changes as $change) {
                    if ($change->table === 'pages') {
                        $pageOwners[$change->recordUid] = $change->payload === [] ? '' : $result->site;
                        $hasGivenUpPage = $hasGivenUpPage || $change->payload === [];
                    }
                }
                $siteResults[$identifier] = $result;
            }
            $pending = $hasGivenUpPage
                ? array_filter($pending, static fn (int|string $identifier): bool => $siteResults[$identifier]->errors !== [])
                : [];
        }
        array_push($results, ...array_values($siteResults));

        return $results;
    }

    /**
     * An editor may have hidden, deleted or changed the last configuration that
     * protected a folder, which belongs to no site and no change of a file.
     *
     * @return list<SiteResult>
     */
    private function endUnusedProtection(bool $dryRun): array
    {
        $name = 'page protection';
        try {
            // Without indexers from files the backend alone decides about them.
            $folders = $this->repository->findTracking(IndexerDefinitions::TABLE) === [] ? [] : $this->pageProtection->findFoldersToEnd();
            if ($folders === []) {
                return [];
            }
            $isIdle = $dryRun
                ? !$this->indexerLock->isHeld()
                : $this->indexerLock->runWhileIdle(function () use (&$folders): void {
                    // An editor may have used one again meanwhile.
                    $folders = $this->pageProtection->findFoldersToEnd();
                    $this->pageProtectionRegistry->end($folders);
                });
            if (!$isIdle) {
                return [new SiteResult($name, errors: [new ConfigurationError('', '', self::INDEXER_IS_RUNNING, true)])];
            }

            return $folders === [] ? [] : [new SiteResult($name, warnings: ['Storage folder ' . implode(', ', $folders) . ' has no indexer configuration with restricted content any more, its page words return to the spelling vocabulary with the next full indexing run.'])];
        } catch (\Throwable $exception) {
            // Typically the database schema is not updated yet during a deployment.
            return [new SiteResult($name, errors: [new ConfigurationError('', '', $exception->getMessage(), true)])];
        }
    }

    /**
     * @param Site|null $site null for a site without files
     * @param list<ConfigurationFile> $files
     * @param list<string> $sharingSites sites with files that use the storage folder of this site
     * @param list<string> $releasedSites sites whose records are free to adopt
     * @param array<int, string> $pageOwners page factors the sites before claimed or gave up
     */
    private function synchronizeSite(string $identifier, ?Site $site, array $files, array $sharingSites, array $releasedSites, bool $dryRun, array $pageOwners = []): SiteResult
    {
        $warnings = [];
        try {
            $records = [];
            $disabled = [];
            $indexers = [];
            $disabledIndexers = [];
            $rankings = [];
            $storagePid = 0;
            $types = [
                $this->synonymRecords->table() => $this->synonymRecords,
                $this->filterRecords->table() => $this->filterRecords,
                FilterRecords::OPTION_TABLE => $this->filterRecords,
            ];
            if ($site instanceof Site) {
                [$definitions, $errors] = $this->reader->read($files);
                $storagePid = $this->featureSettings->getStoragePid($site);
                array_push($errors, ...$this->validateStoragePid($identifier, $storagePid, $sharingSites));
                foreach ([$this->synonymRecords, $this->filterRecords] as $type) {
                    $ofType = array_values(array_filter($definitions, static fn (Definition $definition): bool => $definition->section === $type->section()));
                    [$typeRecords, $typeErrors, $typeWarnings] = $type->build($ofType, $site, $storagePid);
                    array_push($records, ...$typeRecords);
                    array_push($errors, ...$typeErrors);
                    array_push($warnings, ...$typeWarnings);
                    foreach ($ofType as $definition) {
                        if ($definition->isDisabled()) {
                            $disabled[$type->table() . '|' . $definition->key] = $definition;
                        }
                    }
                }
                $ofSection = [];
                foreach ($definitions as $definition) {
                    if ($definition->section !== IndexerDefinitions::SECTION) {
                        continue;
                    }
                    if ($definition->isDisabled()) {
                        $disabledIndexers[$definition->key] = $definition;
                    } else {
                        $ofSection[] = $definition;
                    }
                }
                $options = array_filter($records, static fn (ManagedRecord $record): bool => $record->table === FilterRecords::OPTION_TABLE && $record->language === 0);
                $tags = array_values(array_map(static fn (ManagedRecord $record): string => $record->value('tag'), $options));
                [$indexers, $indexerErrors] = $this->indexerDefinitions->build($ofSection, $site, $storagePid, $tags);
                array_push($errors, ...$indexerErrors);
                $ofRanking = array_values(array_filter($definitions, static fn (Definition $definition): bool => $definition->section === PageRankingPlanner::SECTION . '.pages'));
                [$rankings, $rankingErrors] = $this->rankingPlanner->build($ofRanking, $site, $storagePid);
                array_push($errors, ...$rankingErrors);
                if ($errors !== []) {
                    return new SiteResult($identifier, [], $errors, $warnings);
                }
            }

            [$changes, $uids, $errors] = $this->planner->plan($identifier, $records, $types, $disabled, $releasedSites);
            // Only the plan tells which filters the definitions adopt, and so their languages.
            $translations = $this->filterRecords->findMissingTranslations($records, $uids);
            if ($translations !== []) {
                [$changes, $uids, $errors] = $this->planner->plan($identifier, [...$records, ...$translations], $types, $disabled, $releasedSites);
            }
            if ($errors !== []) {
                return new SiteResult($identifier, [], $errors, $warnings);
            }
            [$indexerChanges, $errors] = $this->indexerPlanner->plan($identifier, $storagePid, $indexers, $disabledIndexers, $releasedSites, $uids);
            if ($errors !== []) {
                return new SiteResult($identifier, [], $errors, $warnings);
            }
            array_push($changes, ...$indexerChanges);
            [$rankingChanges, $errors] = $this->rankingPlanner->plan($identifier, $rankings, $releasedSites, $pageOwners);
            if ($errors !== []) {
                return new SiteResult($identifier, [], $errors, $warnings);
            }
            array_push($changes, ...$rankingChanges);
            $this->repository->assertOneConnection($changes);
            if (!$this->apply($changes, $uids, $dryRun)) {
                return new SiteResult($identifier, [], [new ConfigurationError('', 'site ' . $identifier, self::INDEXER_IS_RUNNING, true)], $warnings);
            }

            return new SiteResult($identifier, $changes, [], $warnings);
        } catch (\Throwable $exception) {
            // Typically the database schema is not updated yet during a deployment.
            return new SiteResult($identifier, [], [new ConfigurationError('', 'site ' . $identifier, $exception->getMessage(), true)], $warnings);
        }
    }

    /**
     * A running indexer keeps the configurations it started with and writes its
     * rows after the cutoff of an ending protection, where they would count as
     * free of protected content.
     *
     * @param list<Change> $changes
     * @param array<string, int> $uids
     * @return bool false if nothing is written because the indexer is running
     */
    private function apply(array $changes, array $uids, bool $dryRun): bool
    {
        $endsProtection = array_filter($changes, static fn (Change $change): bool => $change->unprotectedFolders !== []) !== [];
        if ($dryRun) {
            return !$endsProtection || !$this->indexerLock->isHeld();
        }
        $write = fn () => $this->repository->apply($changes, $uids);
        if ($endsProtection) {
            return $this->indexerLock->runWhileIdle($write);
        }
        $write();

        return true;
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

        return $this->repository->pageExists($storagePid) ? [] : [new ConfigurationError('', $path, $setting . ': page ' . $storagePid . ' does not exist.', true)];
    }
}
