<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class SynonymRepository
{
    public const TABLE = 'tx_ximatypo3kesearchextended_synonym';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * Groups are stored on the same pages as the index rows they apply to, so
     * every site only gets its own groups and its own language IDs.
     *
     * @param string $pageIds comma-separated page IDs
     * @return list<SynonymGroup>
     */
    public function findByPagesAndLanguage(string $pageIds, int $languageId): array
    {
        $pageIdList = GeneralUtility::intExplode(',', $pageIds, true);
        if ($pageIdList === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $rows = $queryBuilder
            ->select('terms', 'mode')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($pageIdList, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        $groups = [];
        foreach ($rows as $row) {
            $group = SynonymGroup::fromRecord((string)$row['terms'], (string)$row['mode']);
            if ($group instanceof SynonymGroup) {
                $groups[] = $group;
            }
        }

        return $groups;
    }
}
