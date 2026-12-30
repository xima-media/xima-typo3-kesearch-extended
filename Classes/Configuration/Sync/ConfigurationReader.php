<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Xima\XimaTypo3KesearchExtended\Ranking\PageRankingPlanner;

/**
 * Merges the files of a site by section and key. A key of a project file
 * replaces the record a set ships under that key.
 *
 * @internal
 */
final readonly class ConfigurationReader
{
    private const SECTIONS = ['synonyms', 'pinned_results', 'expectations', 'filters', 'indexer_configurations', PageRankingPlanner::SECTION];

    /**
     * @param list<ConfigurationFile> $files
     * @return array{list<Definition>, list<ConfigurationError>}
     */
    public function read(array $files): array
    {
        $levels = [];
        $errors = [];
        foreach ($files as $file) {
            try {
                $content = Yaml::parseFile($file->path) ?? [];
            } catch (ParseException $exception) {
                $errors[] = new ConfigurationError($file->name, '', $exception->getMessage());
                continue;
            }
            if (!$this->isMapping($content)) {
                $errors[] = new ConfigurationError($file->name, '', 'Expected a mapping of sections.');
                continue;
            }
            foreach ($content as $section => $records) {
                if (!in_array($section, self::SECTIONS, true)) {
                    $errors[] = new ConfigurationError($file->name, (string)$section, 'Unknown section.');
                    continue;
                }
                $records ??= [];
                if (!$this->isMapping($records)) {
                    $errors[] = new ConfigurationError($file->name, $section, 'Expected a mapping of keys to records.');
                    continue;
                }
                // Page references instead of keys: every page is a record of its own.
                $isRanking = $section === PageRankingPlanner::SECTION;
                if ($isRanking) {
                    foreach (array_diff(array_keys($records), ['pages']) as $key) {
                        $errors[] = new ConfigurationError($file->name, $section . '.' . $key, 'Unknown key.');
                    }
                    $section .= '.pages';
                    $records = $records['pages'] ?? [];
                    if (!$this->isMapping($records)) {
                        $errors[] = new ConfigurationError($file->name, $section, 'Expected a mapping of pages to factors.');
                        continue;
                    }
                }
                foreach ($records as $key => $values) {
                    $definition = new Definition($section, (string)$key, $values, $file);
                    // Sets and project can name one page differently, so both stay until the page is known.
                    $mergeKey = $section . '.' . $definition->key . ($isRanking ? '#' . (int)$file->isProjectFile : '');
                    $existing = $levels[(int)$file->isProjectFile][$mergeKey] ?? null;
                    if ($existing instanceof Definition) {
                        $errors[] = $definition->error('The key is also defined in ' . $existing->file->name . '.');
                    } elseif (!$isRanking && preg_match('/^[a-z0-9_-]+$/D', $definition->key) !== 1) {
                        $errors[] = $definition->error('Keys may only contain lowercase letters, digits, "-" and "_".');
                    }
                    $levels[(int)$file->isProjectFile][$mergeKey] = $definition;
                }
            }
        }

        return [array_values(array_replace($levels[0] ?? [], $levels[1] ?? [])), $errors];
    }

    /**
     * @phpstan-assert-if-true array<mixed> $value
     */
    private function isMapping(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }
}
