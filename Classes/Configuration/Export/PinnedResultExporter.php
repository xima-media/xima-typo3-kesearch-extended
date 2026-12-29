<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationError;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFile;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterOptions;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\LanguageCodes;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\PinnedRecords;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedRecordType;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResult;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResultRepository;

final readonly class PinnedResultExporter implements RecordExporter
{
    private const TABLE = PinnedResultRepository::TABLE;

    public function __construct(
        private ManagedRecordRepository $repository,
        private PinnedRecords $pinnedRecords,
    ) {
    }

    public function export(ExportContext $context): array
    {
        $exports = [];
        foreach ($this->repository->findRecords(self::TABLE, $context->storagePid) as $row) {
            $uid = (int)$row['uid'];
            if ($row['hidden'] || $context->isLinked(self::TABLE, $uid)) {
                continue;
            }
            $pinnedResult = PinnedResult::fromRecord((string)$row['phrases'], (string)$row['records']);
            if (!$pinnedResult instanceof PinnedResult) {
                $context->skip('pinned result ' . $uid, 'it needs a phrase and a result.');
                continue;
            }
            $language = (int)$row['sys_language_uid'];
            $code = $language === LanguageCodes::ALL_LANGUAGES ? '' : $context->languageCode($language);
            if ($code === null) {
                $context->skip('pinned result ' . $uid, 'the site has no code for its language ' . $language . '.');
                continue;
            }
            $values = [
                'phrases' => $pinnedResult->phrases,
                'results' => array_map(static fn (string $record): int|string => self::result($record, $context), $pinnedResult->records),
            ];
            foreach (['starttime', 'endtime'] as $field) {
                if ((int)$row[$field] > 0) {
                    $values[$field] = date(\DateTimeInterface::ATOM, (int)$row[$field]);
                }
            }
            // The same values in several languages are one definition.
            $signature = json_encode([$values, $code === ''], JSON_THROW_ON_ERROR);
            $exports[$signature] ??= ['values' => $values, 'codes' => [], 'languageIds' => []];
            $exports[$signature]['codes'][$uid] = $code;
            $exports[$signature]['languageIds'][$uid] = $language;
        }

        $definitions = [];
        foreach ($exports as ['values' => $values, 'codes' => $codes, 'languageIds' => $languageIds]) {
            if (array_filter($codes) !== []) {
                $values['languages'] = array_values(array_unique($codes));
            }
            $error = $this->findError($context, $values);
            if ($error instanceof ConfigurationError) {
                $context->skip('pinned result ' . implode(', ', array_keys($codes)), $error->message);
                continue;
            }
            $key = $context->uniqueKey($values['phrases'][0], 'pinned');
            $definitions[$key] = $values;
            foreach ($languageIds as $uid => $languageId) {
                $context->exported(self::TABLE, $uid, $key . '@' . $languageId);
            }
        }

        return $definitions;
    }

    private static function result(string $record, ExportContext $context): int|string
    {
        $prefix = PinnedRecordType::Page->value . '_';

        return str_starts_with($record, $prefix) ? $context->page((int)substr($record, strlen($prefix))) : $record;
    }

    /**
     * @param array<string, mixed> $values
     * @return ConfigurationError|null why the synchronisation would reject the values
     */
    private function findError(ExportContext $context, array $values): ?ConfigurationError
    {
        $definition = new Definition($this->pinnedRecords->section(), 'export', $values, new ConfigurationFile('', 'export', true));
        [$records, $errors] = $this->pinnedRecords->build([$definition], $context->site, $context->storagePid);
        $isFree = static fn (int $uid): bool => !$context->isLinked(self::TABLE, $uid);
        foreach ($records as $record) {
            $found = $this->pinnedRecords->findAdoptable($record, null, $isFree, static fn (): bool => false, new FilterOptions($this->repository));
            if ($found instanceof ConfigurationError) {
                $errors[] = $found;
            }
        }

        return $errors[0] ?? null;
    }
}
