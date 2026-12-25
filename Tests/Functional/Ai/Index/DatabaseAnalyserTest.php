<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Schema\SchemaMigrator;
use TYPO3\CMS\Core\Database\Schema\SqlReader;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\HashEmbeddingProvider;

/**
 * Runs the same calls as the database analyser of the install tool.
 */
final class DatabaseAnalyserTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function analysesAVectorColumnAndKeepsIt(): void
    {
        $this->skipWithoutVectorSupport();
        $this->createIndexRecord('Library', 'The library lends books and games.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        $sqlReader = $this->get(SqlReader::class);
        $statements = $sqlReader->getCreateTableStatementArray($sqlReader->getTablesDefinitionString());
        $schemaMigrator = $this->get(SchemaMigrator::class);
        $updates = $schemaMigrator->getUpdateSuggestions($statements);
        $removals = $schemaMigrator->getUpdateSuggestions($statements, true);

        $tableUpdates = array_filter(
            array_merge(...array_values($updates['Default'])),
            static fn (string $statement): bool => str_contains($statement, EmbeddingSchema::TABLE),
        );
        self::assertSame([], $tableUpdates);
        self::assertStringContainsString('zzz_deleted_embedding', implode("\n", $removals['Default']['change']));
        self::assertSame(8, $this->get(EmbeddingSchema::class)->vectorColumnDimensions());
    }
}
