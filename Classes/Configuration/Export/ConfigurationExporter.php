<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFile;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFiles;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationReader;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationSynchronizer;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ExpectationRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\PinnedRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\SiteResult;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\SynonymRecords;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;
use Xima\XimaTypo3KesearchExtended\Ranking\PageRankingPlanner;

/**
 * Writes the records of a site that no file owns into
 * config/sites/<site>/kesearch/<type>.yaml, so that the next synchronisation
 * takes them over.
 *
 * @internal
 */
final readonly class ConfigurationExporter
{
    /** Filters come before the indexer configurations, which refer to their options. */
    public const TYPES = ['synonyms', 'pinned_results', 'expectations', 'filters', 'indexer_configurations', 'ranking'];

    /** Tables whose tracking rows keep their configuration, not a record, while in use. */
    private const PAYLOAD_TABLES = [IndexerDefinitions::TABLE, 'pages'];

    public function __construct(
        private SiteFinder $siteFinder,
        private FeatureSettings $featureSettings,
        private ManagedRecordRepository $repository,
        private ConfigurationFiles $files,
        private ConfigurationReader $reader,
        private FilterRecords $filterRecords,
        private PageRankingPlanner $rankingPlanner,
        private ConfigurationSynchronizer $synchronizer,
        private SynonymRecords $synonymRecords,
        private SynonymExporter $synonymExporter,
        private PinnedRecords $pinnedRecords,
        private PinnedResultExporter $pinnedResultExporter,
        private ExpectationRecords $expectationRecords,
        private ExpectationExporter $expectationExporter,
        private FilterExporter $filterExporter,
        private IndexerConfigurationExporter $indexerConfigurationExporter,
        private PageRankingExporter $pageRankingExporter,
    ) {
    }

    /**
     * @param list<string> $types
     */
    public function export(string $siteIdentifier, array $types, bool $overwrite): ExportResult
    {
        try {
            $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
        } catch (SiteNotFoundException) {
            return new ExportResult(errors: ['There is no site "' . $siteIdentifier . '".']);
        }
        $storagePid = $this->featureSettings->getStoragePid($site);
        if ($storagePid <= 0 || !$this->repository->pageExists($storagePid)) {
            return new ExportResult(errors: ['Set the site setting ' . FeatureSettings::STORAGE_PID . ' of site ' . $siteIdentifier . ' to the folder of its search index.']);
        }

        $directory = $this->files->getProjectFileDirectory($site->getIdentifier()) . '/';
        $getName = fn (string $type): string => $this->files->getFileName($directory . $type . '.yaml');
        $types = array_values(array_intersect(self::TYPES, $types));
        $tracking = $this->repository->findTracking(...$this->repository->managedTables(), ...self::PAYLOAD_TABLES);
        $managedFiles = array_values(array_unique(array_filter(array_column($tracking, 'source_file'))));
        // Paths by type: the files the export may overwrite.
        $replaceable = [];
        foreach ($types as $type) {
            if (!in_array($getName($type), $managedFiles, true)) {
                $replaceable[$type] = $directory . $type . '.yaml';
            }
        }
        // A file that gets no section stays, so what it defines counts for the others.
        $warnings = [];
        do {
            $context = $this->createContext($site, $storagePid, $tracking, $replaceable);
            $sections = $typeWarnings = [];
            foreach ($types as $type) {
                $known = count($context->warnings);
                $sections[$type] = $this->exporter($type)->export($context);
                $typeWarnings[$type] = array_slice($context->warnings, $known);
            }
            $kept = $this->findKeptType($sections, $replaceable);
            foreach ($typeWarnings as $type => $skipped) {
                if ($type === $kept) {
                    array_push($warnings, ...$skipped);
                }
            }
            $types = array_diff($types, [$kept]);
            unset($replaceable[$kept]);
        } while ($kept !== null);
        $context->warnings = [...$warnings, ...$context->warnings];
        $errors = [];
        $contents = [];
        foreach (array_filter($sections) as $type => $section) {
            $path = $directory . $type . '.yaml';
            // Outside the project the recorded names do not tell whether a file is imported.
            if (is_file($path) && (!$this->isInProject($path) || !$this->isInProject(dirname($path)))) {
                $errors[] = $path . ' exists outside the project and is not overwritten. Rename it and export again.';
            } elseif (in_array($getName($type), $managedFiles, true)) {
                $errors[] = $getName($type) . ' holds imported records, which overwriting it would hide. Rename the file and export again.';
            } elseif (is_file($path) && !$overwrite) {
                $errors[] = $getName($type) . ' exists, use --force to overwrite it.';
            } elseif (is_file($path) && $this->mayHoldImportedRecords($site, $storagePid, $tracking, $path)) {
                $errors[] = $getName($type) . ' holds imported records or cannot be read, so it is not overwritten. Rename the file and export again.';
            }
            $contents[$path] = Yaml::dump([$type => $section], 8, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
        }
        if ($errors !== [] || $contents === []) {
            return new ExportResult(warnings: $context->warnings, errors: $errors);
        }

        $errors = $this->write($context, $contents);

        $written = $errors === [] ? array_map($this->files->getFileName(...), array_keys($contents)) : [];

        return new ExportResult($written, $context->warnings, $errors);
    }

    /**
     * Filters and indexer configurations come last: what they can write depends
     * on which files stay.
     *
     * @param array<string, array<mixed>> $sections by type
     * @param array<string, string> $replaceable paths by type
     * @return string|null type whose file was taken for replaceable but stays
     */
    private function findKeptType(array $sections, array $replaceable): ?string
    {
        $dependent = [$this->filterRecords->section(), IndexerDefinitions::SECTION];
        foreach ([...array_diff(self::TYPES, $dependent), ...$dependent] as $type) {
            if (($sections[$type] ?? null) !== [] || !isset($replaceable[$type]) || !is_file($replaceable[$type])) {
                continue;
            }
            // Keeping a file without definitions changes nothing for the others.
            $file = new ConfigurationFile($replaceable[$type], $this->files->getFileName($replaceable[$type]), true);
            if ($this->reader->read([$file])[0] !== []) {
                return $type;
            }
        }

        return null;
    }
    private function isInProject(string $path): bool
    {
        return str_starts_with((string)realpath($path), realpath(Environment::getProjectPath()) . '/');
    }

    /**
     * An imported file can be reached under a name the tracking does not know,
     * for example through a linked directory. So the files records were imported
     * from are compared by where they are, and what the file defines counts too.
     *
     * @param list<array<string, mixed>> $tracking tracking rows of all sites
     */
    private function mayHoldImportedRecords(Site $site, int $storagePid, array $tracking, string $path): bool
    {
        // Sites can share a directory, so the files of all of them are compared.
        $tracking = array_filter($tracking, static fn (array $row): bool => (string)$row['source_file'] !== '');
        foreach (array_column($tracking, 'source_file') as $name) {
            if (str_starts_with((string)$name, 'EXT:')) {
                continue;
            }
            // A file that is gone under its recorded name may be this one.
            $imported = realpath(Environment::getProjectPath() . '/' . $name);
            if ($imported === false || $imported === realpath($path)) {
                return true;
            }
        }
        [$definitions, $errors] = $this->reader->read([new ConfigurationFile($path, $this->files->getFileName($path), true)]);
        if ($errors !== []) {
            return true;
        }
        $imported = [];
        foreach ($tracking as $row) {
            if ($row['site'] === $site->getIdentifier()) {
                $imported[(string)$row['tablename']][] = explode('@', (string)$row['identity'])[0];
            }
        }

        $rankings = [];
        foreach ($definitions as $definition) {
            $table = match ($definition->section) {
                $this->synonymRecords->section() => $this->synonymRecords->table(),
                $this->pinnedRecords->section() => $this->pinnedRecords->table(),
                $this->expectationRecords->section() => $this->expectationRecords->table(),
                $this->filterRecords->section() => $this->filterRecords->table(),
                IndexerDefinitions::SECTION => IndexerDefinitions::TABLE,
                default => null,
            };
            if ($table === null) {
                $rankings[] = $definition;
                continue;
            }
            if (in_array($definition->key, $imported[$table] ?? [], true)) {
                return true;
            }
            $options = $table === FilterRecords::TABLE && is_array($definition->values) ? $definition->values['options'] ?? null : null;
            if (is_array($options) && array_intersect(array_keys($options), $imported[FilterRecords::OPTION_TABLE] ?? []) !== []) {
                return true;
            }
        }
        [$rankedPages, $errors] = $this->rankingPlanner->build($rankings, $site, $storagePid);

        return $errors !== [] || array_intersect(array_keys($rankedPages), $imported['pages'] ?? []) !== [];
    }

    /**
     * Puts the previous files back unless the synchronisation accepts the new
     * ones and takes over every record in them.
     *
     * @param array<string, string> $contents by path
     * @return list<string> errors
     */
    private function write(ExportContext $context, array $contents): array
    {
        // Errors other sites already have must not keep this one from exporting.
        $knownErrors = $this->findErrorsOfOtherSites($context, $this->synchronizer->synchronize(true));
        $backups = [];
        $restoreErrors = [];
        $isAccepted = false;
        try {
            $errors = $this->replaceFiles($contents, $backups);
            if ($errors === []) {
                $errors = $this->verify($context, $knownErrors);
            }
            $isAccepted = $errors === [];
        } finally {
            if ($isAccepted) {
                array_map(unlink(...), array_filter($backups));
            } else {
                $restoreErrors = $this->restoreFiles($backups);
            }
        }

        return [...$errors, ...$restoreErrors];
    }

    /**
     * The previous files are renamed, so restoring them needs no space on the disk.
     *
     * @param array<string, string> $contents by path
     * @param array<string, string|null> $backups filled with the previous file by path, null for a new one
     * @return list<string> errors
     */
    private function replaceFiles(array $contents, array &$backups): array
    {
        foreach ($contents as $path => $content) {
            $name = $this->files->getFileName($path);
            GeneralUtility::mkdir_deep(dirname($path));
            $backup = is_file($path) ? $path . '.' . bin2hex(random_bytes(4)) . '.bak' : null;
            if ($backup !== null && !rename($path, $backup)) {
                return [$name . ' cannot be backed up, so it is not overwritten.'];
            }
            $backups[$path] = $backup;
            if (!GeneralUtility::writeFile($path, $content, true)) {
                return [$name . ' cannot be written.'];
            }
        }

        return [];
    }

    /**
     * @param array<string, string|null> $backups
     * @return list<string> errors
     */
    private function restoreFiles(array $backups): array
    {
        $errors = [];
        foreach ($backups as $path => $backup) {
            if ($backup !== null) {
                if (!rename($backup, $path)) {
                    $errors[] = $path . ' could not be restored, its previous content is in ' . $backup . '.';
                }
            } elseif (is_file($path) && !unlink($path)) {
                $errors[] = $path . ' could not be removed.';
            }
        }

        return $errors;
    }

    /**
     * @param list<string> $knownErrors errors other sites had before the files were written
     * @return list<string>
     */
    private function verify(ExportContext $context, array $knownErrors): array
    {
        $results = $this->synchronizer->synchronize(true);
        $errors = array_values(array_diff($this->findErrorsOfOtherSites($context, $results), $knownErrors));
        $adopted = [];
        foreach ($results as $result) {
            if ($result->site !== $context->site->getIdentifier()) {
                continue;
            }
            array_push($errors, ...array_map(strval(...), $result->errors));
            foreach ($result->changes as $change) {
                if (str_starts_with($change->action, 'adopted')) {
                    $adopted[$change->table][$change->identity()] = $change->recordUid;
                }
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        foreach ($context->exported as [$table, $uid, $identity]) {
            if (($adopted[$table][$identity] ?? 0) !== $uid) {
                $errors[] = 'The synchronisation would not take over the record ' . $uid . ' of ' . $table . '.';
            }
        }

        return $errors;
    }

    /**
     * @param list<SiteResult> $results
     * @return list<string>
     */
    private function findErrorsOfOtherSites(ExportContext $context, array $results): array
    {
        $errors = [];
        foreach ($results as $result) {
            if ($result->site !== $context->site->getIdentifier()) {
                foreach ($result->errors as $error) {
                    $errors[] = $result->site . ': ' . $error;
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<array<string, mixed>> $tracking tracking rows of all sites
     * @param array<string, string> $replaceable paths of the files the export may overwrite, whose keys are free
     */
    private function createContext(Site $site, int $storagePid, array $tracking, array $replaceable): ExportContext
    {
        $files = array_values(array_filter(
            $this->files->findForSite($site),
            static fn (ConfigurationFile $file): bool => !in_array($file->path, $replaceable, true)
        ));
        // Their errors count only once the new files are in place, when the dry run checks them.
        [$definitions] = $this->reader->read($files);
        $takenKeys = [];
        foreach ($definitions as $definition) {
            $takenKeys[$definition->key] = true;
        }
        $section = $this->filterRecords->section();
        $filters = array_values(array_filter($definitions, static fn (Definition $definition): bool => $definition->section === $section));
        [$records] = $this->filterRecords->build($filters, $site, $storagePid);
        $tags = $linked = [];
        foreach ($records as $record) {
            if ($record->table === FilterRecords::OPTION_TABLE) {
                $tags[strtolower($record->value('tag'))] = true;
            } elseif ($record->replaces > 0) {
                $linked[$record->table][$record->replaces] = true;
            }
        }

        $rankingSection = PageRankingPlanner::SECTION . '.pages';
        $rankings = array_values(array_filter($definitions, static fn (Definition $definition): bool => $definition->section === $rankingSection));
        [$rankedPages] = $this->rankingPlanner->build($rankings, $site, $storagePid);

        foreach ($tracking as $row) {
            if ($row['site'] === $site->getIdentifier()) {
                $takenKeys[explode('@', (string)$row['identity'])[0]] = true;
            }
            $isInUse = in_array($row['tablename'], self::PAYLOAD_TABLES, true)
                ? (string)$row['payload'] !== ''
                : (string)$row['source_file'] !== '';
            if ($isInUse) {
                $linked[(string)$row['tablename']][(int)$row['record_uid']] = true;
            }
        }

        return new ExportContext($site, $storagePid, $linked, $takenKeys, $tags, $rankedPages);
    }

    private function exporter(string $type): RecordExporter
    {
        return match ($type) {
            'synonyms' => $this->synonymExporter,
            'pinned_results' => $this->pinnedResultExporter,
            'expectations' => $this->expectationExporter,
            'filters' => $this->filterExporter,
            'indexer_configurations' => $this->indexerConfigurationExporter,
            default => $this->pageRankingExporter,
        };
    }
}
