<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedRecordType;

/**
 * A search result of the files is a page or the table and uid of a record.
 *
 * @internal
 */
final readonly class RecordReferences
{
    public function __construct(
        private ManagedRecordRepository $repository,
        private PageReferences $pages,
    ) {
    }

    /**
     * @param list<ConfigurationError> $errors
     * @return string table and uid, like "pages_12"
     */
    public function resolve(Definition $definition, mixed $result, string $field, Site $site, int $storagePid, array &$errors): string
    {
        if (!is_string($result) || preg_match('/^(\w+)_(\d+)$/D', $result, $matches) !== 1) {
            return PinnedRecordType::Page->value . '_' . $this->pages->resolve($definition, $result, $field, $site, $storagePid, $errors);
        }
        [, $table, $uid] = $matches;
        if (!in_array($table, PinnedRecordType::availableTables(), true)) {
            $errors[] = $definition->error('Records of "' . $table . '" are not supported, only ' . implode(', ', PinnedRecordType::availableTables()) . '.', $field);
        } elseif ($this->repository->findRecordsByUids($table, [(int)$uid]) === []) {
            $errors[] = $definition->error('The record ' . $result . ' does not exist.', $field, true);
        }

        return $table . '_' . (int)$uid;
    }
}
