<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Set\SetDefinition;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

/**
 * The YAML files of a site: those of its sets in Configuration/Sets/<Set>/kesearch/
 * and those of the project in config/sites/<site>/kesearch/.
 */
final readonly class ConfigurationFiles
{
    public function __construct(
        private PackageManager $packageManager,
        private SetRegistry $setRegistry,
        private SiteFinder $siteFinder,
        private FeatureSettings $featureSettings,
    ) {
    }

    /**
     * @return list<ConfigurationFile>
     */
    public function findForSite(Site $site): array
    {
        $files = [];
        $setFiles = $this->findSetFiles();
        if ($setFiles !== []) {
            $setNames = array_map(static fn (SetDefinition $set): string => $set->name, $this->setRegistry->getSets(...$site->getSets()));
            foreach ($setFiles as $file) {
                if (in_array($this->readSetName(dirname($file->path, 2)), $setNames, true)) {
                    $files[] = $file;
                }
            }
        }
        foreach (glob($this->getProjectFileDirectory($site->getIdentifier()) . '/*.yaml') ?: [] as $path) {
            $files[] = new ConfigurationFile($path, $this->getFileName($path), true);
        }

        return $files;
    }

    public function getProjectFileDirectory(string $siteIdentifier): string
    {
        return $this->siteDirectory($siteIdentifier) . '/kesearch';
    }

    /**
     * @return string how messages and the tracking table refer to a project file
     */
    public function getFileName(string $path): string
    {
        $projectPath = Environment::getProjectPath() . '/';

        return str_starts_with($path, $projectPath) ? substr($path, strlen($projectPath)) : $path;
    }

    /**
     * False for a site that was removed, true for one whose configuration TYPO3
     * cannot load at the moment.
     */
    public function hasSiteConfiguration(string $siteIdentifier): bool
    {
        return is_file($this->siteDirectory($siteIdentifier) . '/config.yaml');
    }

    /**
     * Changes with every file and setting the synchronisation reads.
     */
    public function getFingerprint(): string
    {
        $paths = array_map(static fn (ConfigurationFile $file): string => $file->path, $this->findSetFiles());
        $parts = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $directory = $this->siteDirectory($site->getIdentifier());
            array_push($paths, $directory . '/config.yaml', $directory . '/settings.yaml', ...(glob($directory . '/kesearch/*.yaml') ?: []));
            $parts[] = $site->getIdentifier() . ':' . $this->featureSettings->getStoragePid($site);
        }
        foreach ($paths as $path) {
            if (is_file($path)) {
                $parts[] = $path . ':' . filemtime($path) . ':' . filesize($path);
            }
        }

        return hash('sha256', implode("\n", $parts));
    }

    /**
     * @return list<ConfigurationFile>
     */
    private function findSetFiles(): array
    {
        $files = [];
        foreach ($this->packageManager->getActivePackages() as $package) {
            $packagePath = $package->getPackagePath();
            foreach (glob($packagePath . 'Configuration/Sets/*/kesearch/*.yaml') ?: [] as $path) {
                $files[] = new ConfigurationFile($path, 'EXT:' . $package->getPackageKey() . '/' . substr($path, strlen($packagePath)), false);
            }
        }

        return $files;
    }

    private function readSetName(string $setDirectory): ?string
    {
        try {
            $set = Yaml::parseFile($setDirectory . '/config.yaml');
        } catch (ParseException) {
            return null;
        }

        return is_array($set) && is_string($set['name'] ?? null) ? $set['name'] : null;
    }

    private function siteDirectory(string $siteIdentifier): string
    {
        return Environment::getConfigPath() . '/sites/' . $siteIdentifier;
    }
}
