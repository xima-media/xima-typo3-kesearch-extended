<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\IndexerConfiguration;

use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationError;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\PageReferences;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Reference;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Validates the indexer configurations of the files and turns them into the
 * form ke_search reads from YAML. Fields ke_search does not know are options of
 * custom indexers and pass through.
 */
final readonly class IndexerDefinitions
{
    public const SECTION = 'indexer_configurations';

    public const TABLE = 'tx_kesearch_indexerconfig';

    private const RESERVED = [
        'uid', 'pid', 'identifier', 'source', 'sourceFile', 'extensionKey', 'hidden', 'deleted',
        RankingField::FACTOR, RankingField::APPLY_TO_FILES,
    ];

    private const PAGE_LISTS = ['startingpoints_recursive', 'single_pages', 'sysfolder'];

    private const LISTS = [
        'fileext', 'content_fields', 'page_fields', 'page_fields_hidden', 'file_reference_fields', 'file_collections',
        'contenttypes', 'index_page_doctypes', 'directories', 'index_extnews_category_selection', 'category_selection',
        'index_news_category_selection',
    ];

    public function __construct(
        private PageReferences $pages,
    ) {
    }

    /**
     * @param list<Definition> $definitions without the disabled ones
     * @param list<string> $tags tags of the filter options the files of the site define
     * @return array{array<string, IndexerDefinition>, list<ConfigurationError>} definitions by key, errors
     */
    public function build(array $definitions, Site $site, int $storagePid, array $tags): array
    {
        $indexers = [];
        $errors = [];
        foreach ($definitions as $definition) {
            $values = $definition->values;
            if (!is_array($values)) {
                $errors[] = $definition->error('Expected a mapping of fields.');
                continue;
            }
            foreach (['title', 'type'] as $field) {
                if (!is_string($values[$field] ?? null) || trim($values[$field]) === '' || strlen($values[$field]) > 90) {
                    $errors[] = $definition->error('Expected a text of at most 90 bytes.', $field);
                }
            }
            if (!is_bool($values['disabled'] ?? false)) {
                $errors[] = $definition->error('Expected true or false.', 'disabled');
            }
            $replaces = $values['replaces'] ?? 0;
            if (array_key_exists('replaces', $values) && (!is_int($replaces) || $replaces <= 0)) {
                $errors[] = $definition->error('Expected the uid of an indexer configuration.', 'replaces');
                $replaces = 0;
            }
            unset($values['disabled'], $values['replaces']);

            $configuration = [
                'identifier' => $site->getIdentifier() . '.' . $definition->key,
                'storagepid' => $storagePid,
            ];
            foreach ($values as $field => $value) {
                $field = (string)$field;
                if (in_array($field, self::RESERVED, true)) {
                    $errors[] = $definition->error('The name is reserved.', $field);
                } elseif (in_array($field, self::PAGE_LISTS, true)) {
                    $configuration[$field] = $this->pageList($definition, $value, $field, $site, $storagePid, $errors);
                } elseif ($field === 'targetpid') {
                    $configuration[$field] = $this->pages->resolve($definition, $value, $field, $site, $storagePid, $errors);
                } elseif ($field === 'storagepid') {
                    if ($this->pages->resolve($definition, $value, $field, $site, $storagePid, $errors) !== $storagePid) {
                        $errors[] = $definition->error('The index is always stored in the storage folder of the site.', $field);
                    }
                } elseif ($field === 'filteroption') {
                    $configuration[$field] = $this->filterOption($definition, $value, $tags, $errors);
                } elseif ($field === 'ranking_factor') {
                    $configuration[RankingField::FACTOR] = $this->rankingFactor($definition, $value, $errors);
                } elseif ($field === 'ranking_files') {
                    if (!is_bool($value)) {
                        $errors[] = $definition->error('Expected true or false.', $field);
                    }
                    $configuration[RankingField::APPLY_TO_FILES] = (int)(bool)$value;
                } else {
                    $error = $this->validate($field, $value);
                    if ($error !== '') {
                        $errors[] = $definition->error($error, $field);
                    }
                    $configuration[$field] = $value;
                }
            }
            $indexers[$definition->key] = new IndexerDefinition($definition, $configuration, (int)$replaces);
        }

        return [$indexers, $errors];
    }

    private function validate(string $field, mixed $value): string
    {
        if ($field === 'additional_tables') {
            return is_string($value) || $this->isTableList($value) ? '' : 'Expected a text or a mapping of tables.';
        }
        if (in_array($field, self::LISTS, true) && is_array($value)) {
            return array_is_list($value) && array_filter($value, is_scalar(...)) === $value ? '' : 'Expected a list of values.';
        }
        if (!is_scalar($value)) {
            return 'Expected a single value.';
        }
        $config = $GLOBALS['TCA'][self::TABLE]['columns'][$field]['config'] ?? [];
        if (($config['type'] ?? '') === 'check') {
            return in_array($value, [true, false, 0, 1], true) ? '' : 'Expected true or false.';
        }
        // ke_search adds further types at runtime, and stores this switch as "yes" or "no".
        if (($config['type'] ?? '') !== 'select' || isset($config['itemsProcFunc']) || isset($config['foreign_table'])) {
            return '';
        }
        if ($field === 'index_content_with_restrictions' && is_bool($value)) {
            return '';
        }
        $allowed = array_map(strval(...), array_column($config['items'] ?? [], 'value'));

        return in_array((string)$value, $allowed, true) ? '' : 'Expected one of ' . implode(', ', $allowed) . '.';
    }

    private function isTableList(mixed $tables): bool
    {
        if (!is_array($tables)) {
            return false;
        }
        foreach ($tables as $table) {
            if (!is_array($table)) {
                return false;
            }
            foreach ($table as $option) {
                if (!is_scalar($option) && (!is_array($option) || array_filter($option, is_scalar(...)) !== $option)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param list<ConfigurationError> $errors
     */
    private function pageList(Definition $definition, mixed $pages, string $field, Site $site, int $storagePid, array &$errors): string
    {
        if (is_string($pages)) {
            $pages = array_map(
                static fn (string $page): int|string => ctype_digit($page) ? (int)$page : $page,
                array_values(array_filter(array_map(trim(...), explode(',', $pages)), static fn (string $page): bool => $page !== ''))
            );
        } elseif (!is_array($pages)) {
            $pages = [$pages];
        }
        if (!array_is_list($pages)) {
            $errors[] = $definition->error('Expected a list of pages.', $field);

            return '';
        }
        $pageIds = [];
        foreach ($pages as $page) {
            $pageIds[] = $this->pages->resolve($definition, $page, $field, $site, $storagePid, $errors);
        }

        return implode(',', $pageIds);
    }

    /**
     * @param list<string> $tags
     * @param list<ConfigurationError> $errors
     */
    private function filterOption(Definition $definition, mixed $tag, array $tags, array &$errors): Reference|int
    {
        if (!is_string($tag) || !in_array($tag, $tags, true)) {
            $errors[] = $definition->error('Expected the tag of a filter option the files of the site define.', 'filteroption');

            return 0;
        }

        return new Reference(FilterRecords::OPTION_TABLE, [$tag . '@0']);
    }

    /**
     * @param list<ConfigurationError> $errors
     */
    private function rankingFactor(Definition $definition, mixed $factor, array &$errors): float
    {
        $range = $GLOBALS['TCA'][self::TABLE]['columns'][RankingField::FACTOR]['config']['range'];
        if ((!is_int($factor) && !is_float($factor)) || $factor < $range['lower'] || $factor > $range['upper']) {
            $errors[] = $definition->error('Expected a number from ' . $range['lower'] . ' to ' . $range['upper'] . '.', 'ranking_factor');

            return 1.0;
        }

        return (float)$factor;
    }
}
