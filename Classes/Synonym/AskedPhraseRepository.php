<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Phrases the AI provider has answered. They are never asked again, so a
 * rejected proposal stays away even after its record is purged.
 */
final readonly class AskedPhraseRepository
{
    private const TABLE = 'tx_ximatypo3kesearchextended_asked_phrase';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param list<int> $startingPoints
     * @return list<string>
     */
    public function findByPagesAndLanguage(array $startingPoints, int $languageId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return array_map(strval(...), $queryBuilder
            ->select('searchphrase')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('language', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchFirstColumn());
    }

    public function add(int $pageId, int $languageId, string $phrase): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
            'pid' => $pageId,
            'language' => $languageId,
            'searchphrase' => $phrase,
        ]);
    }
}
