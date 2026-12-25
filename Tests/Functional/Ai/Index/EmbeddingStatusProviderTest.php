<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Registry\StatusRegistry;
use TYPO3\CMS\Reports\Status;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingStatusProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\HashEmbeddingProvider;

final class EmbeddingStatusProviderTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;

    protected array $coreExtensionsToLoad = [
        'typo3/cms-reports',
    ];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function withoutAimTheReportNamesThePackage(): void
    {
        $providers = array_values(array_filter(
            $this->get(StatusRegistry::class)->getProviders(),
            static fn (object $provider): bool => $provider instanceof EmbeddingStatusProvider,
        ));
        self::assertCount(1, $providers);

        $status = $this->onlyStatus($providers[0]);

        self::assertSame(ContextualFeedbackSeverity::INFO, $status->getSeverity());
        self::assertStringContainsString('composer require b13/aim', $status->getMessage());
    }

    #[Test]
    public function aDatabaseWithoutVectorsIsNamed(): void
    {
        $status = $this->onlyStatus($this->statusProvider(new HashEmbeddingProvider()));
        $schema = $this->get(EmbeddingSchema::class);

        if ($schema->databaseSupportsVectors()) {
            self::assertStringNotContainsString('MariaDB 11.8', $status->getMessage());
        } else {
            self::assertSame(ContextualFeedbackSeverity::INFO, $status->getSeverity());
            self::assertStringContainsString('need MariaDB 11.8 or later, the database is ' . $schema->databaseVersion(), $status->getMessage());
        }
    }

    #[Test]
    public function reportsAMissingVectorColumn(): void
    {
        $this->skipWithoutVectorSupport();
        $this->dropVectorColumn();

        $status = $this->onlyStatus($this->statusProvider(new HashEmbeddingProvider()));

        self::assertSame(ContextualFeedbackSeverity::WARNING, $status->getSeverity());
        self::assertStringContainsString('kesearch-extended:embeddings', $status->getMessage());
    }

    #[Test]
    public function reportsRecordsWithoutEmbeddingsUntilTheyAreSynchronised(): void
    {
        $this->skipWithoutVectorSupport();
        $provider = new HashEmbeddingProvider();
        $this->createIndexRecord('Library', 'The library lends books and games.');
        $this->synchronizer($provider)->synchronise();
        $this->createIndexRecord('Swimming pool', 'The pool opens at seven.');
        $this->createIndexRecord('', "\n\t\n");

        $status = $this->onlyStatus($this->statusProvider($provider));
        self::assertSame(ContextualFeedbackSeverity::WARNING, $status->getSeverity());
        self::assertStringStartsWith('1 index records have no embedding of the model "demo-model"', $status->getMessage());

        $this->synchronizer($provider)->synchronise();
        $status = $this->onlyStatus($this->statusProvider($provider));
        self::assertSame(ContextualFeedbackSeverity::OK, $status->getSeverity());
        self::assertSame('2 index records have an embedding of the model "demo-model".', $status->getMessage());
    }

    #[Test]
    public function reportsOtherDimensions(): void
    {
        $this->skipWithoutVectorSupport();
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        $status = $this->onlyStatus($this->statusProvider(new HashEmbeddingProvider(12)));

        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        self::assertStringStartsWith('The vector column has 8 dimensions, 12 are configured.', $status->getMessage());
    }

    private function statusProvider(EmbeddingProviderInterface $embeddingProvider): EmbeddingStatusProvider
    {
        return new EmbeddingStatusProvider(
            $embeddingProvider,
            $this->get(EmbeddingSchema::class),
            $this->get(EmbeddingRepository::class),
            $this->get(LanguageServiceFactory::class),
        );
    }

    private function onlyStatus(EmbeddingStatusProvider $statusProvider): Status
    {
        $statuses = $statusProvider->getStatus();
        self::assertCount(1, $statuses);

        return $statuses[0];
    }

    private function dropVectorColumn(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable(EmbeddingSchema::TABLE);
        if ($this->get(EmbeddingSchema::class)->vectorColumnDimensions() !== null) {
            $connection->executeStatement(sprintf('ALTER TABLE %s DROP COLUMN %s', EmbeddingSchema::TABLE, EmbeddingSchema::VECTOR_COLUMN));
        }
    }
}
