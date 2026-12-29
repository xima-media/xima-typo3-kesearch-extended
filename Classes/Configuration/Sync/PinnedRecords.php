<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedRecordType;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;

/**
 * The pinned results of the files: validation, one row per language and the
 * comparison that lets a definition adopt a record created by hand.
 */
final readonly class PinnedRecords implements RecordType
{
    private const FIELDS = ['phrases', 'results', 'languages', 'starttime', 'endtime', 'disabled'];

    private const DATE_FORMATS = ['!Y-m-d', '!Y-m-d H:i', \DateTimeInterface::ATOM];

    public function __construct(
        private ManagedRecordRepository $repository,
        private PageReferences $pages,
    ) {
    }

    public function section(): string
    {
        return 'pinned_results';
    }

    public function table(): string
    {
        return PinnedResultRepository::TABLE;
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

            $phrases = SynonymGroup::readLines(implode("\n", $definition->lines('phrases') ?? []));
            if ($phrases === []) {
                $errors[] = $definition->error('Expected a list of phrases.', 'phrases');
            }
            $columns = [
                'phrases' => implode("\n", $phrases),
                'records' => implode(',', $this->results($definition, $values['results'] ?? null, $site, $storagePid, $errors)),
                'starttime' => $this->time($definition, $values, 'starttime', $errors),
                'endtime' => $this->time($definition, $values, 'endtime', $errors),
                'hidden' => 0,
                'deleted' => 0,
            ];
            foreach (LanguageCodes::ofDefinition($definition, $site, $errors, $warnings) as $language) {
                $records[] = new ManagedRecord(
                    $this->table(),
                    $definition->key . '@' . $language,
                    $language,
                    ['pid' => $storagePid, 'sys_language_uid' => $language, ...$columns],
                    $definition,
                );
            }
        }

        return [$records, $errors, $warnings];
    }

    public function findAdoptable(ManagedRecord $record, ?array $parent, \Closure $isFree, \Closure $collides, FilterOptions $existingOptions): array|ConfigurationError|null
    {
        $phrases = $this->comparablePhrases($record->value('phrases'));
        $candidates = array_values(array_filter(
            $this->repository->findRecords($this->table(), (int)$record->value('pid'), $record->language),
            fn (array $row): bool => $isFree((int)$row['uid']) && $this->comparablePhrases((string)$row['phrases']) === $phrases
        ));
        if (count($candidates) > 1) {
            $uids = implode(', ', array_column($candidates, 'uid'));

            return $record->definition->error('Several pinned results have these phrases, keep one of the records with uid ' . $uids . '.', retryable: true);
        }

        return $candidates[0] ?? null;
    }

    public function findConflict(ManagedRecord $record, ?array $parent, ?array $current, \Closure $collides, FilterOptions $existingOptions): ?ConfigurationError
    {
        return null;
    }

    /**
     * @param list<ConfigurationError> $errors
     * @return list<string> tables and uids
     */
    private function results(Definition $definition, mixed $results, Site $site, int $storagePid, array &$errors): array
    {
        if (!is_array($results) || !array_is_list($results) || $results === []) {
            $errors[] = $definition->error('Expected a list of pages and records.', 'results');

            return [];
        }
        $records = [];
        foreach ($results as $result) {
            if (!is_string($result) || preg_match('/^(\w+)_(\d+)$/D', $result, $matches) !== 1) {
                $records[] = PinnedRecordType::Page->value . '_' . $this->pages->resolve($definition, $result, 'results', $site, $storagePid, $errors);
                continue;
            }
            [, $table, $uid] = $matches;
            if (!in_array($table, PinnedRecordType::availableTables(), true)) {
                $errors[] = $definition->error('Records of "' . $table . '" cannot be pinned, only ' . implode(', ', PinnedRecordType::availableTables()) . '.', 'results');
            } elseif ($this->repository->findRecordsByUids($table, [(int)$uid]) === []) {
                $errors[] = $definition->error('The record ' . $result . ' does not exist.', 'results', true);
            }
            $records[] = $table . '_' . (int)$uid;
        }

        return array_values(array_unique($records));
    }

    /**
     * YAML reads a date without quotes as a time in UTC, so it has to be a text.
     *
     * @param array<mixed> $values
     * @param list<ConfigurationError> $errors
     */
    private function time(Definition $definition, array $values, string $field, array &$errors): int
    {
        $value = $values[$field] ?? null;
        if ($value === null) {
            return 0;
        }
        foreach (is_string($value) ? self::DATE_FORMATS : [] as $format) {
            $time = \DateTimeImmutable::createFromFormat($format, $value);
            if ($time !== false && \DateTimeImmutable::getLastErrors() === false) {
                return $time->getTimestamp();
            }
        }
        $errors[] = $definition->error('Expected a date in quotes like \'2027-01-31\' or \'2027-01-31 08:00\'.', $field);

        return 0;
    }

    /**
     * @return list<string>
     */
    private function comparablePhrases(string $phrases): array
    {
        $comparable = array_map(mb_strtolower(...), SynonymGroup::readLines($phrases));
        sort($comparable, SORT_STRING);

        return $comparable;
    }
}
