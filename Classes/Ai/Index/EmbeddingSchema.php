<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Index;

use Doctrine\DBAL\Exception as DbalException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * TYPO3's SQL parser knows no VECTOR type, so ext_tables.sql declares the embedding
 * table without its vector column, and this class adds the column with its vector
 * index. A changed number of dimensions is never applied here, because it would
 * discard every stored vector.
 */
final readonly class EmbeddingSchema
{
    public const TABLE = 'tx_ximatypo3kesearchextended_embedding';
    public const VECTOR_COLUMN = 'embedding';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * The distance functions exist in MariaDB only; MySQL's VECTOR type has none of them.
     */
    public function databaseSupportsVectors(): bool
    {
        try {
            $this->connection()->executeQuery("SELECT VEC_DISTANCE_COSINE(VEC_FromText('[1,0]'), VEC_FromText('[0,1]'))");
        } catch (DbalException) {
            return false;
        }

        return true;
    }

    public function databaseVersion(): string
    {
        return (string)$this->connection()->executeQuery('SELECT VERSION()')->fetchOne();
    }

    public function tableExists(): bool
    {
        return $this->connection()->createSchemaManager()->tablesExist([self::TABLE]);
    }

    /**
     * Read from information_schema, which works with or without the driver middleware.
     */
    public function vectorColumnDimensions(): ?int
    {
        $type = $this->connection()->executeQuery(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [self::TABLE, self::VECTOR_COLUMN],
        )->fetchOne();

        return is_string($type) && preg_match('/^vector\((\d+)\)$/i', $type, $matches) === 1 ? (int)$matches[1] : null;
    }

    /**
     * @return bool whether the column was added
     * @throws EmbeddingSchemaException
     */
    public function ensureVectorColumn(int $dimensions): bool
    {
        if (!$this->databaseSupportsVectors()) {
            throw new EmbeddingSchemaException(
                sprintf('Embeddings need MariaDB 11.8 or later, the database is %s.', $this->databaseVersion()),
                1798200001,
            );
        }
        if (!$this->tableExists()) {
            throw new EmbeddingSchemaException(
                sprintf('The table %s is missing. Update the database schema first.', self::TABLE),
                1798200002,
            );
        }

        $existing = $this->vectorColumnDimensions();
        if ($existing === $dimensions) {
            return false;
        }
        if ($existing !== null) {
            throw new EmbeddingSchemaException(
                sprintf(
                    'The vector column has %d dimensions, %d are configured. Remove the column with "ALTER TABLE %s DROP COLUMN %s" to calculate all embeddings again.',
                    $existing,
                    $dimensions,
                    self::TABLE,
                    self::VECTOR_COLUMN,
                ),
                1798200003,
            );
        }

        // Rows left from a removed column have no vector and could not take the new one.
        $this->connection()->truncate(self::TABLE);
        $this->connection()->executeStatement(sprintf(
            'ALTER TABLE %1$s ADD COLUMN %2$s VECTOR(%3$d) NOT NULL, ADD VECTOR INDEX %2$s (%2$s)',
            self::TABLE,
            self::VECTOR_COLUMN,
            $dimensions,
        ));

        return true;
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
