<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;

/**
 * The synonym groups of the files: validation, one row per language and the
 * comparison that lets a group adopt a record created by hand.
 */
final readonly class SynonymRecords
{
    private const FIELDS = ['terms', 'mode', 'languages', 'disabled'];

    private const ALL_LANGUAGES = -1;

    /**
     * @param list<Definition> $definitions
     * @return array{list<ManagedRecord>, list<ConfigurationError>, list<string>} records, errors, warnings
     */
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
                $records[] = new ManagedRecord($language, [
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

    /**
     * Whether a record holds the same set of terms, in any order and case.
     *
     * @param array<string, mixed> $row
     */
    public function isSameGroup(array $row, ManagedRecord $record): bool
    {
        $terms = $this->comparableTerms((string)$row['terms']);

        return $terms !== [] && $terms === $this->comparableTerms((string)$record->columns['terms']);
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
     * A code is a language code like "de" or a locale like "de-CH".
     *
     * @param list<string> $codes
     * @return array{list<int>, list<string>} language IDs and unknown codes
     */
    private function resolveLanguages(array $codes, Site $site): array
    {
        $languageIds = [];
        $unknown = [];
        foreach ($codes as $code) {
            $found = false;
            foreach ($site->getAllLanguages() as $language) {
                $locale = $language->getLocale();
                $names = [$locale->getLanguageCode(), str_replace('_', '-', $locale->getName())];
                if (in_array(strtolower($code), array_map(strtolower(...), $names), true)) {
                    $languageIds[] = $language->getLanguageId();
                    $found = true;
                }
            }
            if (!$found) {
                $unknown[] = $code;
            }
        }

        return [array_values(array_unique($languageIds)), $unknown];
    }
}
