<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Indexing;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Reads the parts of the index table that keywords, word parts and freshness depend on
 * from the database, because they can differ from the definitions of ke_search
 * and this extension on tables that existed before the extension was installed.
 *
 * @internal
 */
class IndexSchema
{
    public const COMBINED_INDEX = 'tx_ximatypo3kesearchextended_contentkeywords';

    public const KEYWORDS_INDEX = 'tx_ximatypo3kesearchextended_keywords';

    public const WORD_PARTS_INDEX = 'tx_ximatypo3kesearchextended_wordparts';

    private const TABLE = 'tx_kesearch_index';

    /**
     * @var array<string, bool>
     */
    private array $existingIndexes = [];

    /**
     * @var list<string>|null
     */
    private ?array $integerColumns = null;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * MySQL only matches columns together that share one FULLTEXT index.
     */
    public function hasCombinedIndex(): bool
    {
        return $this->hasIndex(self::COMBINED_INDEX);
    }

    /**
     * Missing until the database schema has been updated after installing the
     * extension, like the keywords column itself.
     */
    public function hasKeywordsIndex(): bool
    {
        return $this->hasIndex(self::KEYWORDS_INDEX);
    }

    public function hasWordPartsIndex(): bool
    {
        return $this->hasIndex(self::WORD_PARTS_INDEX);
    }

    /**
     * Includes the columns that other extensions add for their indexers. Like in
     * MySQL and MariaDB, the case of the name does not matter.
     */
    public function hasIntegerColumn(string $column): bool
    {
        $this->integerColumns ??= array_map(mb_strtolower(...), $this->getMySqlConnection(self::TABLE)?->executeQuery(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND DATA_TYPE IN ('int', 'bigint')",
            [self::TABLE]
        )->fetchFirstColumn() ?? []);

        return in_array(mb_strtolower($column), $this->integerColumns, true);
    }

    /**
     * A FULLTEXT index needs one collation for all its columns, so the
     * keywords follow the title column of ke_search. The word parts follow it
     * too, so they fold letters like the columns they are built from.
     *
     * @return array{charset: string, collation: string}|null null while the table does not exist yet
     */
    public function findContentCollation(): ?array
    {
        return $this->findCollation(self::TABLE, 'title');
    }

    /**
     * @return array{charset: string, collation: string}|null null while the table does not exist yet
     */
    public function findCollation(string $table, string $column): ?array
    {
        $row = $this->getMySqlConnection($table)?->executeQuery(
            'SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->fetchAssociative();
        if (!is_array($row) || !$this->isIdentifier($row['CHARACTER_SET_NAME']) || !$this->isIdentifier($row['COLLATION_NAME'])) {
            return null;
        }

        return ['charset' => $row['CHARACTER_SET_NAME'], 'collation' => $row['COLLATION_NAME']];
    }

    private function hasIndex(string $indexName): bool
    {
        if (isset($this->existingIndexes[$indexName])) {
            return $this->existingIndexes[$indexName];
        }

        $connection = $this->getMySqlConnection(self::TABLE);
        $this->existingIndexes[$indexName] = $connection instanceof Connection && $connection->executeQuery(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [self::TABLE, $indexName]
        )->fetchOne() !== false;

        return $this->existingIndexes[$indexName];
    }

    private function getMySqlConnection(string $table): ?Connection
    {
        $connection = $this->connectionPool->getConnectionForTable($table);

        return $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform ? $connection : null;
    }

    private function isIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\w+$/', $value) === 1;
    }
}
