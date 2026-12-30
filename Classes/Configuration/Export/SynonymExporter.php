<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationError;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFile;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterOptions;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\SynonymRecords;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

/**
 * @internal
 */
final readonly class SynonymExporter implements RecordExporter
{
    private const ALL_LANGUAGES = -1;

    public function __construct(
        private ManagedRecordRepository $repository,
        private SynonymRecords $synonymRecords,
    ) {
    }

    public function export(ExportContext $context): array
    {
        $groups = [];
        foreach ($this->repository->findRecords(SynonymRepository::TABLE, $context->storagePid) as $row) {
            $uid = (int)$row['uid'];
            if ($row['hidden'] || $context->isLinked(SynonymRepository::TABLE, $uid)) {
                continue;
            }
            $group = SynonymGroup::fromRecord((string)$row['terms'], (string)$row['mode']);
            if (!$group instanceof SynonymGroup) {
                $context->skip('synonym group ' . $uid, 'it needs at least two different terms.');
                continue;
            }
            $language = (int)$row['sys_language_uid'];
            $code = $language === self::ALL_LANGUAGES ? '' : $context->languageCode($language);
            if ($code === null) {
                $context->skip('synonym group ' . $uid, 'the site has no code for its language ' . $language . '.');
                continue;
            }
            // Groups with the same terms in several languages are one definition.
            $signature = json_encode([$group->terms, $group->isOneWay, $code === ''], JSON_THROW_ON_ERROR);
            $groups[$signature] ??= ['group' => $group, 'codes' => [], 'languageIds' => []];
            $groups[$signature]['codes'][$uid] = $code;
            $groups[$signature]['languageIds'][$uid] = $language;
        }

        $definitions = [];
        foreach ($groups as ['group' => $group, 'codes' => $codes, 'languageIds' => $languageIds]) {
            $values = ['terms' => $group->terms];
            if ($group->isOneWay) {
                $values['mode'] = SynonymGroup::MODE_ONE_WAY;
            }
            if (array_filter($codes) !== []) {
                $values['languages'] = array_values(array_unique($codes));
            }
            $conflict = $this->findConflict($context, $values);
            if ($conflict instanceof ConfigurationError) {
                $context->skip('synonym group ' . implode(', ', array_keys($codes)), $conflict->message);
                continue;
            }
            $key = $context->uniqueKey($group->terms[0], 'synonym');
            $definitions[$key] = $values;
            foreach ($languageIds as $uid => $languageId) {
                $context->exported(SynonymRepository::TABLE, $uid, $key . '@' . $languageId);
            }
        }

        return $definitions;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function findConflict(ExportContext $context, array $values): ?ConfigurationError
    {
        $definition = new Definition($this->synonymRecords->section(), 'export', $values, new ConfigurationFile('', 'export', true));
        [$records] = $this->synonymRecords->build([$definition], $context->site, $context->storagePid);
        $isFree = static fn (int $uid): bool => !$context->isLinked(SynonymRepository::TABLE, $uid);
        foreach ($records as $record) {
            $found = $this->synonymRecords->findAdoptable($record, null, $isFree, static fn (): bool => false, new FilterOptions($this->repository));
            if ($found instanceof ConfigurationError) {
                return $found;
            }
        }

        return null;
    }
}
