<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use Tpwd\KeSearch\Lib\SearchHelper;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Filters and their options of the files: validation and the comparison that
 * lets a filter adopt a record created by hand, together with its options.
 */
final readonly class FilterRecords implements RecordType
{
    public const TABLE = 'tx_kesearch_filters';

    public const OPTION_TABLE = 'tx_kesearch_filteroptions';

    private const SWITCHES = ['markAllCheckboxes', 'shownumberofresults', 'alphabeticalsorting'];

    private const FIELDS = ['title', 'rendertype', 'target_pid', 'amount', ...self::SWITCHES, 'options', 'translations', 'replaces', 'disabled'];

    private const PAGE_LISTS = ['automated_tagging', 'automated_tagging_exclude'];

    private const OPTION_FIELDS = ['title', 'translations', ...self::PAGE_LISTS];

    private const COPIED = ['pid', 'rendertype', 'target_pid', 'amount', ...self::SWITCHES, 'options'];

    private const OPTION_COPIED = ['pid', 'tag', ...self::PAGE_LISTS];

    private const SORTING_STEP = 256;

    public function __construct(
        private ManagedRecordRepository $repository,
        private PageReferences $pages,
    ) {
    }

    public function section(): string
    {
        return 'filters';
    }

    public function table(): string
    {
        return self::TABLE;
    }

    public function build(array $definitions, Site $site, int $storagePid): array
    {
        $records = [];
        $errors = [];
        $warnings = [];
        $tags = [];
        foreach ($definitions as $definition) {
            $values = $definition->values;
            if (!is_array($values)) {
                $errors[] = $definition->error('Expected a mapping of fields.');
                continue;
            }
            array_push($errors, ...$this->validateFields($definition, $values, self::FIELDS));
            if (!is_bool($values['disabled'] ?? false)) {
                $errors[] = $definition->error('Expected true or false.', 'disabled');
            }
            if ($definition->isDisabled()) {
                continue;
            }
            $options = $values['options'] ?? [];
            if (!is_array($options) || ($options !== [] && array_is_list($options))) {
                $errors[] = $definition->error('Expected a mapping of tags to options.', 'options');
                continue;
            }

            $columns = [
                'pid' => $storagePid,
                'sys_language_uid' => 0,
                'l10n_parent' => 0,
                'title' => $this->title($definition, $values, '', $errors),
                'rendertype' => $this->renderType($definition, $values, $errors),
                'target_pid' => isset($values['target_pid'])
                    ? $this->pages->resolve($definition, $values['target_pid'], 'target_pid', $site, $storagePid, $errors)
                    : 0,
                'amount' => $this->amount($definition, $values, $errors),
                'options' => new Reference(self::OPTION_TABLE, array_map(static fn (int|string $tag): string => $tag . '@0', array_keys($options)), true),
            ];
            foreach (self::SWITCHES as $field) {
                $value = $values[$field] ?? (bool)$this->default($field);
                if (!is_bool($value)) {
                    $errors[] = $definition->error('Expected true or false.', $field);
                }
                $columns[$field] = (int)(bool)$value;
            }
            $columns += ['hidden' => 0, 'deleted' => 0];

            $replaces = $values['replaces'] ?? 0;
            if (array_key_exists('replaces', $values) && (!is_int($replaces) || $replaces <= 0)) {
                $errors[] = $definition->error('Expected the uid of a filter.', 'replaces');
                $replaces = 0;
            }

            $record = new ManagedRecord(self::TABLE, $definition->key . '@0', 0, $columns, $definition, copiedColumns: self::COPIED, replaces: (int)$replaces);
            $filterRecords = $this->withTranslations($record, $definition->key, $values, '', $site, $errors, $warnings);
            $languages = array_map(static fn (ManagedRecord $record): int => $record->language, array_slice($filterRecords, 1));

            $optionRecords = [];
            $position = 0;
            foreach ($options as $key => $option) {
                $tag = (string)$key;
                $path = 'options.' . $tag;
                $error = $this->validateTag($tag);
                if ($error === '' && isset($tags[strtolower($tag)])) {
                    $error = 'The tag is also used by ' . $tags[strtolower($tag)] . '.';
                }
                if ($error === '' && !is_array($option)) {
                    $error = 'Expected a mapping of fields.';
                }
                if ($error !== '') {
                    $errors[] = $definition->error($error, $path);
                    continue;
                }
                /** @var array<mixed> $option */
                $tags[strtolower($tag)] = 'filters.' . $definition->key;

                array_push($errors, ...$this->validateFields($definition, $option, self::OPTION_FIELDS, $path . '.'));
                $columns = [
                    'pid' => $storagePid,
                    'sys_language_uid' => 0,
                    'l10n_parent' => 0,
                    'title' => $this->title($definition, $option, $path . '.', $errors),
                    'tag' => $tag,
                ];
                foreach (self::PAGE_LISTS as $field) {
                    $columns[$field] = $this->pageList($definition, $option[$field] ?? [], $path . '.' . $field, $site, $storagePid, $errors);
                }
                $columns += ['sorting' => ++$position * self::SORTING_STEP, 'hidden' => 0, 'deleted' => 0];

                $record = new ManagedRecord(self::OPTION_TABLE, $tag . '@0', 0, $columns, $definition, self::TABLE . '|' . $definition->key . '@0', self::OPTION_COPIED);
                array_push($optionRecords, ...$this->withTranslations($record, $tag, $option, $path . '.', $site, $errors, $warnings, $languages));
            }

            // A filter comes before its options: they are only adopted through it.
            array_push($records, array_shift($filterRecords), ...$optionRecords, ...$filterRecords);
        }

        return [$records, $errors, $warnings];
    }

    /**
     * A translated filter lists translated options, so its options need one in
     * every language the filter has, also one the file does not translate.
     *
     * @param list<ManagedRecord> $records
     * @param array<string, int> $uids uids of the existing records by table and identity
     * @return list<ManagedRecord> the option translations the records lack
     */
    public function findMissingTranslations(array $records, array $uids): array
    {
        $defined = array_flip(array_map(static fn (ManagedRecord $record): string => $record->key(), $records));
        $filterUids = array_filter($uids, static fn (string $key): bool => str_starts_with($key, self::TABLE . '|'), ARRAY_FILTER_USE_KEY);
        $retired = [];
        foreach ($this->repository->findTracking() as $tracking) {
            if ($tracking['tablename'] === self::TABLE && !in_array((int)$tracking['record_uid'], $filterUids, true)) {
                $retired[(int)$tracking['record_uid']] = true;
            }
        }
        $languages = [];
        $missing = [];
        foreach ($records as $record) {
            if ($record->table !== self::OPTION_TABLE || $record->language !== 0) {
                continue;
            }
            $uid = $uids[$record->parent] ?? 0;
            if ($uid === 0) {
                continue;
            }
            $languages[$uid] ??= array_map(intval(...), array_column(array_filter(
                $this->repository->findTranslations(self::TABLE, $uid),
                static fn (array $translation): bool => !isset($retired[(int)$translation['uid']])
            ), 'sys_language_uid'));
            $tag = explode('@', $record->identity)[0];
            foreach (array_unique($languages[$uid]) as $language) {
                if ($language > 0 && !isset($defined[self::OPTION_TABLE . '|' . $tag . '@' . $language])) {
                    $missing[] = $this->translation($record, $tag, $language, null);
                }
            }
        }

        return $missing;
    }
    public function findAdoptable(ManagedRecord $record, ?array $parent, \Closure $isFree, \Closure $collides): array|ConfigurationError|null
    {
        return $record->table === self::TABLE
            ? $this->findAdoptableFilter($record, $isFree)
            : $this->findAdoptableOption($record, $parent, $isFree, $collides);
    }

    public function findConflict(ManagedRecord $record, ?array $parent, ?array $current, \Closure $collides): ?ConfigurationError
    {
        if ($record->table !== self::OPTION_TABLE || $record->language !== 0) {
            return null;
        }
        // Tags are the identity of options: a second one would be indistinguishable,
        // also one of another folder in the same filter.
        $storagePid = (int)$record->value('pid');
        $tag = $record->value('tag');
        $foreign = $parent === null ? [] : array_filter(
            $this->foreignOptions($parent, $storagePid),
            static fn (array $row): bool => (int)$row['uid'] !== (int)($current['uid'] ?? 0) && strcasecmp((string)$row['tag'], $tag) === 0
        );
        // Options for all languages cannot be adopted, wherever they are assigned.
        $inFolder = [...$this->findOptionsByTag($record), ...$this->findOptionsByTag($record, -1)];
        $candidates = [
            ...array_filter($inFolder, static fn (array $row): bool => $collides(self::OPTION_TABLE, $row)),
            ...$foreign,
        ];

        return $candidates === [] ? null : $this->tagConflict($record, $candidates);
    }

    /**
     * @return list<array<string, mixed>> options of the storage folder with the tag of the record
     */
    private function findOptionsByTag(ManagedRecord $record, int $languageId = 0): array
    {
        $tag = $record->value('tag');

        return array_values(array_filter(
            $this->repository->findRecords(self::OPTION_TABLE, (int)$record->value('pid'), $languageId),
            static fn (array $row): bool => strcasecmp((string)$row['tag'], $tag) === 0
        ));
    }

    /**
     * @param list<array<string, mixed>> $options
     */
    private function tagConflict(ManagedRecord $record, array $options): ConfigurationError
    {
        $uids = implode(', ', array_column($options, 'uid'));
        $path = 'options.' . $record->value('tag');

        return $record->definition->error('The tag is already used by the option with uid ' . $uids . ', which this filter does not adopt.', $path, true);
    }

    /**
     * @param \Closure(int): bool $isFree
     * @return array<string, mixed>|ConfigurationError|null
     */
    private function findAdoptableFilter(ManagedRecord $record, \Closure $isFree): array|ConfigurationError|null
    {
        $storagePid = (int)$record->value('pid');
        if ($record->replaces > 0) {
            $target = $this->repository->findRecord(self::TABLE, $record->replaces);
            if ($target === null || $target['deleted'] || (int)$target['pid'] !== $storagePid
                || (int)$target['sys_language_uid'] !== 0 || !$isFree($record->replaces)
            ) {
                return $record->definition->error('There is no filter with uid ' . $record->replaces . ' on the storage folder that no file owns.', 'replaces', true);
            }
            return $target;
        }

        $options = $record->columns['options'];
        $tags = $options instanceof Reference
            ? $this->comparableTags(array_map(static fn (int|string $identity): string => explode('@', (string)$identity)[0], $options->entries))
            : [];
        $candidates = [];
        foreach ($this->repository->findRecords(self::TABLE, $storagePid, 0) as $row) {
            if (!$isFree((int)$row['uid'])) {
                continue;
            }
            $optionRows = $this->repository->findRecordsByUids(self::OPTION_TABLE, $this->uids((string)$row['options']));
            // An option of another folder cannot be adopted, so neither can its filter.
            if ($this->comparableTags(array_map(strval(...), array_column($optionRows, 'tag'))) !== $tags
                || $this->comparableTags(array_map(strval(...), array_column($this->foreignOptions($row, $storagePid), 'tag'))) !== []
            ) {
                continue;
            }
            // Without options there are no tags to recognise the filter by.
            if ($tags === [] && ($row['title'] !== $record->columns['title'] || $row['rendertype'] !== $record->columns['rendertype'])) {
                continue;
            }
            $candidates[] = $row;
        }
        if (count($candidates) > 1) {
            $uids = implode(', ', array_column($candidates, 'uid'));

            return $record->definition->error('Several filters have these options, choose one of the uids ' . $uids . ' with "replaces".', retryable: true);
        }

        return $candidates[0] ?? null;
    }

    /**
     * @param array<string, mixed> $filter
     * @return list<array<string, mixed>> options of the filter that are stored outside the storage folder
     */
    private function foreignOptions(array $filter, int $storagePid): array
    {
        return array_values(array_filter(
            $this->repository->findRecordsByUids(self::OPTION_TABLE, $this->uids((string)$filter['options'])),
            static fn (array $option): bool => (int)$option['pid'] !== $storagePid
        ));
    }

    /**
     * @param array<string, mixed>|null $filter
     * @param \Closure(int): bool $isFree
     * @param \Closure(string, array<string, mixed>): bool $collides
     * @return array<string, mixed>|ConfigurationError|null
     */
    private function findAdoptableOption(ManagedRecord $record, ?array $filter, \Closure $isFree, \Closure $collides): array|ConfigurationError|null
    {
        $candidates = array_values(array_filter(
            $this->findOptionsByTag($record),
            static fn (array $row): bool => $isFree((int)$row['uid'])
        ));
        if ($candidates === []) {
            return null;
        }
        $attached = $filter === null ? [] : $this->uids((string)$filter['options']);
        $isAttached = static fn (array $row): bool => in_array((int)$row['uid'], $attached, true);
        if (array_filter($candidates, $isAttached) !== []) {
            $candidates = array_values(array_filter($candidates, static fn (array $row): bool => $isAttached($row) || $collides(self::OPTION_TABLE, $row)));
        }
        if (count($candidates) > 1 || !$isAttached($candidates[0])) {
            return $this->tagConflict($record, $candidates);
        }

        return $candidates[0];
    }

    /**
     * @param array<mixed> $values
     * @param list<ConfigurationError> $errors
     * @param list<string> $warnings
     * @param list<int> $requiredLanguages languages that need a translation, also without one in the file
     * @return non-empty-list<ManagedRecord> the record and its translations
     */
    private function withTranslations(ManagedRecord $record, string $key, array $values, string $path, Site $site, array &$errors, array &$warnings, array $requiredLanguages = []): array
    {
        $definition = $record->definition;
        $translations = $values['translations'] ?? [];
        if (!is_array($translations) || ($translations !== [] && array_is_list($translations))) {
            $errors[] = $definition->error('Expected a mapping of language codes to fields.', $path . 'translations');

            return [$record];
        }

        // Locales come last, so "de-CH" wins over "de".
        uksort($translations, static fn (int|string $a, int|string $b): int => str_contains((string)$a, '-') <=> str_contains((string)$b, '-'));
        $titles = [];
        foreach ($translations as $code => $translation) {
            $translationPath = $path . 'translations.' . $code;
            if (!is_array($translation)) {
                $errors[] = $definition->error('Expected a mapping of fields.', $translationPath);
                continue;
            }
            array_push($errors, ...$this->validateFields($definition, $translation, ['title'], $translationPath . '.'));
            $title = $this->title($definition, $translation, $translationPath . '.', $errors);
            $languages = LanguageCodes::resolve((string)$code, $site);
            if ($languages === []) {
                $warnings[] = (string)$definition->error('The site has no language "' . $code . '", skipped.', $path . 'translations');
            } elseif ($languages === [0]) {
                $warnings[] = (string)$definition->error('"' . $code . '" is the default language of the site, skipped.', $path . 'translations');
            }
            foreach ($languages as $language) {
                if ($language > 0) {
                    $titles[$language] = $title;
                }
            }
        }
        $titles += array_fill_keys($requiredLanguages, null);
        ksort($titles);

        $records = [$record];
        foreach ($titles as $language => $title) {
            $records[] = $this->translation($record, $key, $language, $title);
        }

        return $records;
    }

    /**
     * @param string|null $title null without one in the file: a new record gets the default title
     */
    private function translation(ManagedRecord $record, string $key, int $language, ?string $title): ManagedRecord
    {
        $columns = [
            ...$record->columns,
            'sys_language_uid' => $language,
            'l10n_parent' => new Reference($record->table, [$record->identity]),
        ];
        $initialColumns = [];
        if ($title === null) {
            unset($columns['title']);
            $initialColumns = ['title' => $record->value('title')];
        } else {
            $columns['title'] = $title;
        }

        return new ManagedRecord($record->table, $key . '@' . $language, $language, $columns, $record->definition, $record->key(), initialColumns: $initialColumns);
    }

    /**
     * @param array<mixed> $values
     * @param list<string> $allowed
     * @return list<ConfigurationError>
     */
    private function validateFields(Definition $definition, array $values, array $allowed, string $path = ''): array
    {
        return array_values(array_map(
            static fn (string $field): ConfigurationError => $definition->error('Unknown field.', $path . $field),
            array_diff(array_map(strval(...), array_keys($values)), $allowed)
        ));
    }

    private function validateTag(string $tag): string
    {
        if (stripos($tag, (string)SearchHelper::$systemCategoryPrefix) === 0) {
            return 'Tags starting with "' . SearchHelper::$systemCategoryPrefix . '" belong to categories.';
        }
        $valid = SearchHelper::makeTag($tag, false);

        return $tag === $valid && strlen($tag) <= 255 ? '' : 'Not a valid tag, ke_search would use "' . $valid . '".';
    }

    /**
     * @param array<mixed> $values
     * @param list<ConfigurationError> $errors
     */
    private function title(Definition $definition, array $values, string $path, array &$errors): string
    {
        $title = $values['title'] ?? null;
        if (!is_string($title) || trim($title) === '' || strlen($title) > 255) {
            $errors[] = $definition->error('Expected a text of at most 255 bytes.', $path . 'title');

            return '';
        }

        return $title;
    }

    /**
     * @param array<mixed> $values
     * @param list<ConfigurationError> $errors
     */
    private function renderType(Definition $definition, array $values, array &$errors): string
    {
        $config = $GLOBALS['TCA'][self::TABLE]['columns']['rendertype']['config'];
        $allowed = array_column($config['items'], 'value');
        $renderType = $values['rendertype'] ?? $config['default'];
        if (!in_array($renderType, $allowed, true)) {
            $errors[] = $definition->error('Expected one of ' . implode(', ', $allowed) . '.', 'rendertype');

            return '';
        }

        return (string)$renderType;
    }

    /**
     * @param array<mixed> $values
     * @param list<ConfigurationError> $errors
     */
    private function amount(Definition $definition, array $values, array &$errors): int
    {
        $amount = $values['amount'] ?? $this->default('amount');
        if (!is_int($amount) || $amount < 0) {
            $errors[] = $definition->error('Expected a number of at least 0.', 'amount');

            return 0;
        }

        return $amount;
    }

    /**
     * @param list<ConfigurationError> $errors
     */
    private function pageList(Definition $definition, mixed $pages, string $field, Site $site, int $storagePid, array &$errors): string
    {
        if (!is_array($pages) || !array_is_list($pages) || count($pages) > 99) {
            $errors[] = $definition->error('Expected a list of at most 99 pages.', $field);

            return '';
        }
        $pageIds = [];
        foreach ($pages as $page) {
            $pageIds[] = $this->pages->resolve($definition, $page, $field, $site, $storagePid, $errors);
        }

        return implode(',', $pageIds);
    }

    private function default(string $field): int
    {
        return (int)($GLOBALS['TCA'][self::TABLE]['columns'][$field]['config']['default'] ?? 0);
    }

    /**
     * @param array<string> $tags
     * @return list<string> without the options ke_search generates from categories
     */
    private function comparableTags(array $tags): array
    {
        $comparable = array_values(array_filter(
            array_map(strtolower(...), $tags),
            static fn (string $tag): bool => !str_starts_with($tag, SearchHelper::$systemCategoryPrefix)
        ));
        sort($comparable, SORT_STRING);

        return $comparable;
    }

    /**
     * @return list<int>
     */
    private function uids(string $list): array
    {
        return array_values(array_filter(array_map(intval(...), explode(',', $list))));
    }
}
