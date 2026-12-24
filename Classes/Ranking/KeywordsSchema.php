<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Reads the parts of the index table that keywords depend on from the
 * database, because they can differ from the definitions of ke_search and
 * this extension on tables that existed before the extension was installed.
 */
class KeywordsSchema
{
    public const COMBINED_INDEX = 'tx_ximatypo3kesearchextended_contentkeywords';

    private const TABLE = 'tx_kesearch_index';

    private ?bool $hasCombinedIndex = null;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * MySQL only matches columns together that share one FULLTEXT index.
     */
    public function hasCombinedIndex(): bool
    {
        if ($this->hasCombinedIndex !== null) {
            return $this->hasCombinedIndex;
        }

        $connection = $this->getMySqlConnection();
        $this->hasCombinedIndex = $connection instanceof Connection && $connection->executeQuery(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [self::TABLE, self::COMBINED_INDEX]
        )->fetchOne() !== false;

        return $this->hasCombinedIndex;
    }

    /**
     * A FULLTEXT index needs one collation for all its columns, so the
     * keywords follow the title column of ke_search.
     *
     * @return array{charset: string, collation: string}|null null while the table does not exist yet
     */
    public function findContentCollation(): ?array
    {
        $row = $this->getMySqlConnection()?->executeQuery(
            'SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [self::TABLE, 'title']
        )->fetchAssociative();
        if (!is_array($row) || !$this->isIdentifier($row['CHARACTER_SET_NAME']) || !$this->isIdentifier($row['COLLATION_NAME'])) {
            return null;
        }

        return ['charset' => $row['CHARACTER_SET_NAME'], 'collation' => $row['COLLATION_NAME']];
    }

    private function getMySqlConnection(): ?Connection
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);

        return $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform ? $connection : null;
    }

    private function isIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\w+$/', $value) === 1;
    }
}
