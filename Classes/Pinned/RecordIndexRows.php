<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;

/**
 * Finds the index rows of pages and records, translations included.
 *
 * @internal
 */
final readonly class RecordIndexRows
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * Several searched folders can hold an index row of the same record.
     *
     * @param list<string> $records table and uid, like "pages_12"
     * @param string $condition SQL condition the index rows have to meet
     * @return array<int, non-empty-list<int>> index uids by position of the record in the list, in that order
     */
    public function find(array $records, string $condition): array
    {
        $positions = [];
        foreach ($records as $position => $record) {
            if (preg_match('/^(\w+)_(\d+)$/', $record, $matches) === 1) {
                $positions[$matches[1]][(int)$matches[2]] ??= $position;
            }
        }

        $found = [];
        foreach ($positions as $table => $positionsByUid) {
            $type = PinnedRecordType::tryFrom($table);
            if ($type === null || !isset($GLOBALS['TCA'][$table])) {
                continue;
            }
            if ($type !== PinnedRecordType::Page) {
                $positionsByUid = $this->withTranslations($table, $positionsByUid);
            }
            // The condition is literal SQL of ke_search, so it is not mixed with parameters.
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IndexSearch::TABLE);
            $queryBuilder->getRestrictions()->removeAll();
            $uids = array_map(static fn (int $uid): string => $queryBuilder->quote((string)$uid), array_keys($positionsByUid));
            $rows = $queryBuilder
                ->select('uid')
                ->addSelectLiteral($type->uidExpression() . ' AS record_uid')
                ->from(IndexSearch::TABLE)
                ->where(
                    '(' . $condition . ')',
                    $queryBuilder->expr()->or(...array_map(
                        static fn (string $indexType): string => $queryBuilder->expr()->eq('type', $queryBuilder->quote($indexType)),
                        $type->indexTypes(),
                    )),
                    $type->uidExpression() . ' IN (' . implode(',', $uids) . ')',
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $found[$positionsByUid[(int)$row['record_uid']]][] = (int)$row['uid'];
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * The index row of a translated record has the uid of the translation.
     *
     * @param array<int, int> $positionsByUid
     * @return array<int, int>
     */
    private function withTranslations(string $table, array $positionsByUid): array
    {
        $parentField = (string)($GLOBALS['TCA'][$table]['ctrl']['transOrigPointerField'] ?? '');
        if ($parentField === '') {
            return $positionsByUid;
        }
        // Whether a translation is visible is up to the index.
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid')
            ->addSelect($parentField . ' AS parent_uid')
            ->from($table)
            ->where($queryBuilder->expr()->in($parentField, $queryBuilder->createNamedParameter(array_keys($positionsByUid), Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($rows as $row) {
            $positionsByUid[(int)$row['uid']] ??= $positionsByUid[(int)$row['parent_uid']];
        }

        return $positionsByUid;
    }
}
