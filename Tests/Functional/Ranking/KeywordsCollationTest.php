<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ranking;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Schema\SchemaMigrator;
use TYPO3\CMS\Core\Database\Schema\SqlReader;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\KeywordsSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;

/**
 * Builds an index table that existed before the extension was installed: the
 * columns of ke_search have another collation than the table default, which a
 * column added later gets.
 */
final class KeywordsCollationTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;

    private const CONTENT_COLUMNS = ['title' => 'text', 'content' => 'mediumtext', 'hidden_content' => 'mediumtext'];

    private ?string $originalCreateTable = null;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    /**
     * Later tests of this class reuse the database and only truncate its tables.
     */
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        if ($this->originalCreateTable !== null) {
            $this->getConnection()->executeStatement('DROP TABLE tx_kesearch_index');
            $this->getConnection()->executeStatement($this->originalCreateTable);
        }
        parent::tearDown();
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function existingTableDataProvider(): array
    {
        return [
            'update from a version without keywords' => [false],
            'keywords column with the table default' => [true],
        ];
    }

    #[Test]
    #[DataProvider('existingTableDataProvider')]
    public function keywordsFindResultsAfterTheSchemaUpdate(bool $keepKeywordsColumn): void
    {
        $this->buildExistingTable($keepKeywordsColumn);

        $this->updateDatabaseSchema();

        $this->importIndex();
        $this->setRequestSite($this->createSite('boost', 1, [FeatureSettings::BOOST_KEYWORDS => true]));
        self::assertSame(['Library'], array_keys($this->searchScores('study')));
    }

    #[Test]
    public function keywordsOnlyBoostResultsUntilTheSchemaUpdate(): void
    {
        $this->buildExistingTable(true);
        $this->importIndex();

        $this->setRequestSite($this->createSite('boost', 1, [FeatureSettings::BOOST_KEYWORDS => true]));

        self::assertSame(['Shoulder bag', 'Notebook fair'], array_keys($this->searchScores('notebook')));
        self::assertSame([], $this->searchScores('study'));
    }

    #[Test]
    public function searchWorksWithoutTheKeywordsColumnUntilTheSchemaUpdate(): void
    {
        $this->buildExistingTable(false);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');

        $this->setRequestSite($this->createSite('boost', 1, [FeatureSettings::BOOST_KEYWORDS => true]));

        self::assertSame(['Notebook fair', 'Shoulder bag'], array_keys($this->searchScores('notebook')));
    }

    private function buildExistingTable(bool $keepKeywordsColumn): void
    {
        $connection = $this->getConnection();
        $this->originalCreateTable = (string)$connection->executeQuery('SHOW CREATE TABLE tx_kesearch_index')->fetchAllNumeric()[0][1];
        $tableCollation = (string)$connection->executeQuery(
            'SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['tx_kesearch_index']
        )->fetchOne();
        $otherCollation = $tableCollation === 'utf8mb4_general_ci' ? 'utf8mb4_unicode_ci' : 'utf8mb4_general_ci';

        $alterations = ['DROP INDEX ' . KeywordsSchema::COMBINED_INDEX];
        foreach (self::CONTENT_COLUMNS as $column => $type) {
            $alterations[] = sprintf('MODIFY %s %s CHARACTER SET utf8mb4 COLLATE %s', $column, $type, $otherCollation);
        }
        $alterations[] = $keepKeywordsColumn
            ? sprintf('MODIFY %s text CHARACTER SET utf8mb4 COLLATE %s', RankingField::KEYWORDS, $tableCollation)
            : sprintf('DROP INDEX %1$s, DROP COLUMN %1$s', RankingField::KEYWORDS);
        $connection->executeStatement('ALTER TABLE tx_kesearch_index ' . implode(', ', $alterations));
    }

    /**
     * Applies the add and change suggestions like extension:setup. Core also
     * tries to give the ke_search columns the table default, which MySQL refuses
     * for columns of a FULLTEXT index, so failing statements are expected.
     */
    private function updateDatabaseSchema(): void
    {
        $sqlReader = $this->get(SqlReader::class);
        $schemaMigrator = $this->get(SchemaMigrator::class);
        $statements = $sqlReader->getCreateTableStatementArray($sqlReader->getTablesDefinitionString());
        $suggestions = array_merge_recursive(...array_values($schemaMigrator->getUpdateSuggestions($statements)));
        $selectedStatements = [];
        foreach (['add', 'change', 'create_table', 'change_table'] as $action) {
            $selectedStatements += $suggestions[$action] ?? [];
        }

        $schemaMigrator->migrate($statements, $selectedStatements);
    }

    private function importIndex(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
        $this->getConnection()->update('tx_kesearch_index', [RankingField::KEYWORDS => 'notebook, bag'], ['uid' => 2]);
        $this->getConnection()->update('tx_kesearch_index', [RankingField::KEYWORDS => 'study'], ['uid' => 3]);
    }

    private function getConnection(): Connection
    {
        return $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
    }
}
