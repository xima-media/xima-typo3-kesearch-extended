<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * The synonym groups of the files: validation, one row per language and the
 * comparison that lets a group adopt a record created by hand.
 */
final readonly class SynonymRecords implements RecordType
{
    private const FIELDS = ['terms', 'mode', 'languages', 'disabled'];

    private const ALL_LANGUAGES = -1;

    public function __construct(
        private ManagedRecordRepository $repository,
    ) {
    }

    public function section(): string
    {
        return 'synonyms';
    }

    public function table(): string
    {
        return SynonymRepository::TABLE;
    }

    public function build(array $definitions, Site $site, int $storagePid): array
    {
        $records = [];
        $errors = [];
        $warnings = [];
        foreach ($definitions as $definition) {
            $values = $definition->values;
            if (!is_array($values)) {
                $errors[] = $definition->error('Expected a mapping of fields.');
                continue;
            }
            foreach (array_diff(array_map(strval(...), array_keys($values)), self::FIELDS) as $field) {
                $errors[] = $definition->error('Unknown field.', $field);
            }
            if (!is_bool($values['disabled'] ?? false)) {
                $errors[] = $definition->error('Expected true or false.', 'disabled');
            }
            if ($definition->isDisabled()) {
                continue;
            }

            $mode = $values['mode'] ?? SynonymGroup::MODE_EQUIVALENT;
            if ($mode !== SynonymGroup::MODE_EQUIVALENT && $mode !== SynonymGroup::MODE_ONE_WAY) {
                $errors[] = $definition->error('Expected "equivalent" or "one_way".', 'mode');
                continue;
            }
            $terms = $values['terms'] ?? null;
            $group = $this->isListOfLines($terms) ? SynonymGroup::fromRecord(implode("\n", $terms), $mode) : null;
            if (!$group instanceof SynonymGroup) {
                $errors[] = $definition->error('Expected a list of at least two different terms.', 'terms');
                continue;
            }
            $languages = [self::ALL_LANGUAGES];
            if (array_key_exists('languages', $values)) {
                if (!$this->isListOfLines($values['languages']) || $values['languages'] === []) {
                    $errors[] = $definition->error('Expected a list of language codes.', 'languages');
                    continue;
                }
                [$languages, $unknown] = $this->resolveLanguages($values['languages'], $site);
                foreach ($unknown as $code) {
                    $warnings[] = (string)$definition->error('The site has no language "' . $code . '", skipped.', 'languages');
                }
            }
            foreach ($languages as $language) {
                $records[] = new ManagedRecord(SynonymRepository::TABLE, $definition->key . '@' . $language, $language, [
                    'pid' => $storagePid,
                    'sys_language_uid' => $language,
                    'terms' => implode("\n", $group->terms),
                    'mode' => $mode,
                    'hidden' => 0,
                    'deleted' => 0,
                ], $definition);
            }
        }

        return [$records, $errors, $warnings];
    }

    public function findAdoptable(ManagedRecord $record, ?array $parent, \Closure $isFree, \Closure $collides, FilterOptions $existingOptions): array|ConfigurationError|null
    {
        // A group holds the same set of terms, in any order and case.
        $terms = $this->comparableTerms($record->value('terms'));
        $candidates = array_values(array_filter(
            $this->repository->findRecords(SynonymRepository::TABLE, (int)$record->value('pid'), $record->language),
            fn (array $row): bool => $isFree((int)$row['uid']) && $this->comparableTerms((string)$row['terms']) === $terms
        ));
        if (count($candidates) > 1) {
            $uids = implode(', ', array_column($candidates, 'uid'));

            return $record->definition->error('Several groups have these terms, keep one of the records with uid ' . $uids . '.', retryable: true);
        }

        return $candidates[0] ?? null;
    }

    public function findConflict(ManagedRecord $record, ?array $parent, ?array $current, \Closure $collides, FilterOptions $existingOptions): ?ConfigurationError
    {
        return null;
    }

    /**
     * @return list<string>
     */
    private function comparableTerms(string $terms): array
    {
        $comparable = array_map(mb_strtolower(...), SynonymGroup::fromRecord($terms, SynonymGroup::MODE_EQUIVALENT)->terms ?? []);
        sort($comparable, SORT_STRING);

        return $comparable;
    }

    /**
     * @phpstan-assert-if-true list<string> $value
     */
    private function isListOfLines(mixed $value): bool
    {
        return is_array($value) && array_is_list($value)
            && array_filter($value, static fn (mixed $entry): bool => !is_string($entry) || preg_match('/\R/u', $entry) !== 0) === [];
    }

    /**
     * @param list<string> $codes
     * @return array{list<int>, list<string>} language IDs and unknown codes
     */
    private function resolveLanguages(array $codes, Site $site): array
    {
        $languageIds = [];
        $unknown = [];
        foreach ($codes as $code) {
            $found = LanguageCodes::resolve($code, $site);
            if ($found === []) {
                $unknown[] = $code;
            }
            array_push($languageIds, ...$found);
        }

        return [array_values(array_unique($languageIds)), $unknown];
    }
}
