<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Quality\Expectation;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationRepository;

/**
 * The search expectations of the files: validation, one row per language and
 * the comparison that lets a definition adopt a record created by hand.
 *
 * @internal
 */
final readonly class ExpectationRecords implements RecordType
{
    private const FIELDS = ['phrase', 'result', 'within', 'absent', 'user_groups', 'languages', 'disabled'];

    public function __construct(
        private ManagedRecordRepository $repository,
        private RecordReferences $records,
    ) {
    }

    public function section(): string
    {
        return 'expectations';
    }

    public function table(): string
    {
        return ExpectationRepository::TABLE;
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

            $phrase = $values['phrase'] ?? null;
            if (!is_string($phrase) || trim($phrase) === '' || preg_match('/\R/u', $phrase) === 1) {
                $errors[] = $definition->error('Expected a phrase.', 'phrase');
                $phrase = '';
            }
            if (!is_bool($values['absent'] ?? false)) {
                $errors[] = $definition->error('Expected true or false.', 'absent');
            }
            $isAbsent = ($values['absent'] ?? false) === true;
            $within = $values['within'] ?? Expectation::DEFAULT_MAX_POSITION;
            if (!is_int($within) || $within < 1) {
                $errors[] = $definition->error('Expected a number from 1.', 'within');
                $within = 1;
            } elseif ($isAbsent && isset($values['within'])) {
                $errors[] = $definition->error('A result that has to be absent has no position.', 'within');
            }
            $columns = [
                'phrase' => trim($phrase),
                'record' => $this->records->resolve($definition, $values['result'] ?? null, 'result', $site, $storagePid, $errors),
                'absent' => (int)$isAbsent,
                'max_position' => $within,
                'user_groups' => implode(',', $this->userGroups($definition, $values['user_groups'] ?? [], $errors)),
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
        $comparable = $this->comparable($record->columns);
        $candidates = array_values(array_filter(
            $this->repository->findRecords($this->table(), (int)$record->value('pid'), $record->language),
            fn (array $row): bool => $isFree((int)$row['uid']) && $this->comparable($row) === $comparable
        ));
        if (count($candidates) > 1) {
            $uids = implode(', ', array_column($candidates, 'uid'));

            return $record->definition->error('Several expectations have this phrase, result and user groups, keep one of the records with uid ' . $uids . '.', retryable: true);
        }

        return $candidates[0] ?? null;
    }

    public function findConflict(ManagedRecord $record, ?array $parent, ?array $current, \Closure $collides, FilterOptions $existingOptions): ?ConfigurationError
    {
        return null;
    }

    /**
     * @param list<ConfigurationError> $errors
     * @return list<int>
     */
    private function userGroups(Definition $definition, mixed $userGroups, array &$errors): array
    {
        if (!is_array($userGroups) || !array_is_list($userGroups) || array_filter($userGroups, is_int(...)) !== $userGroups) {
            $errors[] = $definition->error('Expected a list of uids.', 'user_groups');

            return [];
        }
        $userGroups = array_values(array_unique($userGroups));
        $existing = array_map(intval(...), array_column($this->repository->findRecordsByUids('fe_groups', $userGroups), 'uid'));
        foreach (array_diff($userGroups, $existing) as $uid) {
            $errors[] = $definition->error('The user group ' . $uid . ' does not exist.', 'user_groups', true);
        }

        return $userGroups;
    }

    /**
     * @param array<string, mixed> $columns
     * @return array{string, string, list<int>}
     */
    private function comparable(array $columns): array
    {
        $userGroups = GeneralUtility::intExplode(',', (string)$columns['user_groups'], true);
        sort($userGroups);

        return [mb_strtolower(trim((string)$columns['phrase'])), (string)$columns['record'], $userGroups];
    }
}
