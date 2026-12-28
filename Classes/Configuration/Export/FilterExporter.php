<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

use Tpwd\KeSearch\Lib\SearchHelper;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFile;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;

final readonly class FilterExporter implements RecordExporter
{
    private const TABLE = FilterRecords::TABLE;

    private const OPTION_TABLE = FilterRecords::OPTION_TABLE;

    private const ALL_LANGUAGES = -1;

    public function __construct(
        private ManagedRecordRepository $repository,
        private FilterRecords $filterRecords,
    ) {
    }

    public function export(ExportContext $context): array
    {
        foreach ($this->repository->findRecords(self::TABLE, $context->storagePid, self::ALL_LANGUAGES) as $row) {
            if (!$row['hidden']) {
                $context->skip('filter ' . $row['uid'], 'files cannot define records for all languages.');
            }
        }

        $definitions = [];
        foreach ($this->repository->findRecords(self::TABLE, $context->storagePid, 0) as $filter) {
            $uid = (int)$filter['uid'];
            if ($filter['hidden'] || $context->isLinked(self::TABLE, $uid)) {
                continue;
            }
            $columns = $GLOBALS['TCA'][self::TABLE]['columns'];
            if (!$this->isTitle((string)$filter['title'])) {
                $context->skip('filter ' . $uid, 'it has no title.');
                continue;
            }
            if (!in_array($filter['rendertype'], array_column($columns['rendertype']['config']['items'], 'value'), true)) {
                $context->skip('filter ' . $uid, 'files cannot define its type "' . $filter['rendertype'] . '".');
                continue;
            }

            $values = ['title' => (string)$filter['title'], 'rendertype' => (string)$filter['rendertype']];
            foreach (['markAllCheckboxes', 'shownumberofresults', 'alphabeticalsorting'] as $field) {
                if ((bool)$filter[$field] !== (bool)($columns[$field]['config']['default'] ?? false)) {
                    $values[$field] = (bool)$filter[$field];
                }
            }
            if ((int)$filter['amount'] !== (int)($columns['amount']['config']['default'] ?? 0)) {
                $values['amount'] = max(0, (int)$filter['amount']);
            }
            $targetPage = (int)$filter['target_pid'];
            if ($targetPage > 0) {
                // The synchronisation would reset a target the file cannot name.
                if (!$this->repository->pageExists($targetPage)) {
                    $context->skip('filter ' . $uid, 'its target page ' . $targetPage . ' does not exist.');
                    continue;
                }
                $values['target_pid'] = $context->page($targetPage);
            }
            [$translations, $translationUids] = $this->translations($context, self::TABLE, $uid);
            $values += $translations;
            $options = $this->options($context, $filter);
            if ($options === [] && $this->hasOptionOfAFile($context, $filter)) {
                $context->skip('filter ' . $uid, 'files already define its options.');
                continue;
            }
            if (!$filter['alphabeticalsorting'] && !$this->keepsOrder($filter, array_column($options, 'uid'))) {
                $context->skip('filter ' . $uid, 'its options would change their order, as some the file leaves out come before others.');
                continue;
            }
            if ($options !== []) {
                $values['options'] = array_map(static fn (array $option): array => $option['values'], $options);
            }
            if (!$this->isRecognised($context, $uid, $values)) {
                $values['replaces'] = $uid;
                $context->warn('filter ' . $uid . ' is named with "replaces", which only fits this database: its options do not identify it.');
            }

            $key = $context->uniqueKey((string)$filter['title'], 'filter');
            $definitions[$key] = $values;
            $this->exported($context, self::TABLE, $key, $uid, $translationUids);
            foreach ($options as $tag => $option) {
                $context->tags[strtolower((string)$tag)] = true;
                $this->exported($context, self::OPTION_TABLE, (string)$tag, $option['uid'], $option['translationUids']);
            }
        }

        return $definitions;
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<array{uid: int, values: array<string, mixed>, translationUids: array<int, int>}> options by tag, in their order
     */
    private function options(ExportContext $context, array $filter): array
    {
        $uids = array_values(array_filter(array_map(intval(...), explode(',', (string)$filter['options']))));
        $rows = array_column($this->repository->findRecordsByUids(self::OPTION_TABLE, $uids), null, 'uid');
        $options = [];
        foreach ($uids as $uid) {
            $row = $rows[$uid] ?? null;
            $tag = (string)($row['tag'] ?? '');
            if ($row === null || $row['hidden'] || str_starts_with(strtolower($tag), (string)SearchHelper::$systemCategoryPrefix)) {
                continue;
            }
            $reason = $this->findOptionProblem($context, $row, (int)$filter['uid']);
            if ($reason !== '') {
                $context->skip('option ' . $uid . ' (' . $tag . ')', $reason);
                continue;
            }
            $values = ['title' => (string)$row['title']];
            foreach (['automated_tagging', 'automated_tagging_exclude'] as $field) {
                $pageIds = $this->pageIds((string)$row[$field]);
                if ($pageIds !== []) {
                    $values[$field] = array_map($context->page(...), $pageIds);
                }
            }
            [$translations, $translationUids] = $this->translations($context, self::OPTION_TABLE, $uid);
            $options[$tag] = ['uid' => $uid, 'values' => $values + $translations, 'translationUids' => $translationUids];
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $filter
     */
    private function hasOptionOfAFile(ExportContext $context, array $filter): bool
    {
        $uids = array_values(array_filter(array_map(intval(...), explode(',', (string)$filter['options']))));
        foreach ($this->repository->findRecordsByUids(self::OPTION_TABLE, $uids) as $option) {
            if (!$option['hidden'] && isset($context->tags[strtolower((string)$option['tag'])])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The synchronisation lists the options of the file first and keeps the others after them.
     *
     * @param array<string, mixed> $filter
     * @param list<int> $written
     */
    private function keepsOrder(array $filter, array $written): bool
    {
        $uids = array_values(array_filter(array_map(intval(...), explode(',', (string)$filter['options']))));
        $existing = array_column($this->repository->findRecordsByUids(self::OPTION_TABLE, $uids), 'uid');
        $listed = array_values(array_intersect($uids, $existing));

        return array_slice($listed, 0, count($written)) === $written;
    }

    /**
     * @param array<string, mixed> $option
     */
    private function findOptionProblem(ExportContext $context, array $option, int $filterUid): string
    {
        $uid = (int)$option['uid'];
        $tag = (string)$option['tag'];
        if ((int)$option['pid'] !== $context->storagePid || (int)$option['sys_language_uid'] !== 0) {
            return 'it is not a default language record of the storage folder.';
        }
        if ($context->isLinked(self::OPTION_TABLE, $uid) || isset($context->tags[strtolower($tag)])) {
            return 'a file already defines its tag.';
        }
        if ($tag !== SearchHelper::makeTag($tag, false) || strlen($tag) > 255) {
            return 'its tag is not valid.';
        }
        if (!$this->isTitle((string)$option['title'])) {
            return 'it has no title.';
        }
        foreach ($this->pageIds($option['automated_tagging'] . ',' . $option['automated_tagging_exclude']) as $pageId) {
            if (!$this->repository->pageExists($pageId)) {
                return 'its page ' . $pageId . ' does not exist.';
            }
        }
        $otherFilters = array_filter(
            $this->repository->findRecordsListing(self::TABLE, 'options', $uid),
            static fn (array $row): bool => (int)$row['uid'] !== $filterUid && (int)$row['l10n_parent'] !== $filterUid
        );
        if ($otherFilters !== []) {
            return 'it belongs to several filters.';
        }
        $sameTag = array_filter(
            [
                ...$this->repository->findRecords(self::OPTION_TABLE, $context->storagePid, 0),
                ...$this->repository->findRecords(self::OPTION_TABLE, $context->storagePid, self::ALL_LANGUAGES),
            ],
            static fn (array $row): bool => (int)$row['uid'] !== $uid && strcasecmp((string)$row['tag'], $tag) === 0
                && (!$row['hidden'] || !$context->isLinked(self::OPTION_TABLE, (int)$row['uid']))
        );

        return $sameTag === [] ? '' : 'the option ' . implode(', ', array_column($sameTag, 'uid')) . ' has the same tag.';
    }

    /**
     * @return list<int>
     */
    private function pageIds(string $list): array
    {
        return array_values(array_filter(array_map(intval(...), explode(',', $list))));
    }

    /**
     * @return array{array{translations?: array<string, array{title: string}>}, array<int, int>}
     *         what to write, and the language of each written translation by uid
     */
    private function translations(ExportContext $context, string $table, int $uid): array
    {
        $byCode = [];
        $rows = array_filter(
            $this->repository->findTranslations($table, $uid),
            static fn (array $row): bool => !$context->isLinked($table, (int)$row['uid'])
        );
        // The synchronisation cannot choose between translations, also if all but one are hidden.
        $perLanguage = array_count_values(array_column($rows, 'sys_language_uid'));
        foreach ($rows as $row) {
            if ($row['hidden']) {
                continue;
            }
            $code = $context->languageCode((int)$row['sys_language_uid']);
            if ($code === null) {
                $context->skip('translation ' . $row['uid'], 'the site has no code for its language ' . $row['sys_language_uid'] . '.');
            } elseif (!$this->isTitle((string)$row['title'])) {
                $context->skip('translation ' . $row['uid'], 'it has no title.');
            } else {
                $byCode[$code][] = $row;
            }
        }
        ksort($byCode);

        $translations = [];
        $languageIds = [];
        foreach ($byCode as $code => $rows) {
            if ($perLanguage[$rows[0]['sys_language_uid']] > 1) {
                $context->skip('translations ' . implode(', ', array_column($rows, 'uid')), 'keep one per language, hidden ones included.');
                continue;
            }
            $translations[$code] = ['title' => (string)$rows[0]['title']];
            $languageIds[(int)$rows[0]['uid']] = (int)$rows[0]['sys_language_uid'];
        }

        return [$translations === [] ? [] : ['translations' => $translations], $languageIds];
    }

    /**
     * @param array<int, int> $translationUids language by uid
     */
    private function exported(ExportContext $context, string $table, string $key, int $uid, array $translationUids): void
    {
        $context->exported($table, $uid, $key . '@0');
        foreach ($translationUids as $translationUid => $languageId) {
            $context->exported($table, $translationUid, $key . '@' . $languageId);
        }
    }

    /**
     * Whether the synchronisation finds the filter without being told its uid.
     *
     * @param array<string, mixed> $values
     */
    private function isRecognised(ExportContext $context, int $uid, array $values): bool
    {
        $definition = new Definition($this->filterRecords->section(), 'export', $values, new ConfigurationFile('', 'export', true));
        [$records] = $this->filterRecords->build([$definition], $context->site, $context->storagePid);
        $isFree = static fn (int $candidate): bool => !$context->isLinked(self::TABLE, $candidate);
        $found = isset($records[0]) ? $this->filterRecords->findAdoptable($records[0], null, $isFree, static fn (): bool => false) : null;

        return is_array($found) && (int)$found['uid'] === $uid;
    }

    private function isTitle(string $title): bool
    {
        return trim($title) !== '' && strlen($title) <= 255;
    }
}
