<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGeneratorInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGuard;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerRefusal;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\UnavailableAnswerGenerator;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorQueryEmbedder;
use Xima\XimaTypo3KesearchExtended\Command\ProposeSynonymsCommand;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseEmbeddingsCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;

/**
 * Runs with b13/aim missing or installed but not loaded, depending on the Composer setup.
 */
final class WithoutAimTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function embeddingsFailWithAHintToInstallAim(): void
    {
        $provider = $this->get(EmbeddingProviderInterface::class);
        self::assertInstanceOf(UnavailableEmbeddingProvider::class, $provider);
        self::assertSame(768, $provider->dimensions());

        $this->expectException(EmbeddingFailedException::class);
        $this->expectExceptionCode(1798190001);
        $this->expectExceptionMessage('composer require b13/aim');

        $provider->embed('text');
    }

    #[Test]
    public function theSyncCommandNamesTheMissingPackageBeforeTouchingTheDatabase(): void
    {
        $tester = new CommandTester($this->get(SynchroniseEmbeddingsCommand::class));
        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Embeddings need the extension b13/aim', $tester->getDisplay());
        self::assertNull($this->get(EmbeddingSchema::class)->vectorColumnDimensions());
    }

    #[Test]
    public function theSynonymCommandNamesTheMissingPackageAndCreatesNothing(): void
    {
        $tester = new CommandTester($this->get(ProposeSynonymsCommand::class));
        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Synonym proposals need the extension b13/aim', $tester->getDisplay());
        self::assertSame(0, $this->get(ConnectionPool::class)->getConnectionForTable(SynonymRepository::TABLE)->count('*', SynonymRepository::TABLE, []));
    }

    #[Test]
    public function visitorQueriesGetNoEmbeddingAndNoError(): void
    {
        $request = new ServerRequest('https://example.com/search', 'GET', null, [], ['REMOTE_ADDR' => '203.0.113.7']);

        self::assertNull($this->get(VisitorQueryEmbedder::class)->embed('text', $request));
    }

    #[Test]
    public function answersAreRefusedWithoutAim(): void
    {
        $site = $this->createSite('answers-without-aim', 1, [FeatureSettings::ANSWER => true]);
        $request = (new ServerRequest('https://example.com/', 'POST', null, [], ['REMOTE_ADDR' => '203.0.113.7']))
            ->withAttribute('site', $site);

        self::assertInstanceOf(UnavailableAnswerGenerator::class, $this->get(AnswerGeneratorInterface::class));
        self::assertSame(AnswerRefusal::NoProvider, $this->get(AnswerGuard::class)->refusal($request, 'When are you open?'));
    }

    #[Test]
    public function withSemanticResultsEnabledTheKeywordSearchAnswers(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
        $keywordResults = $this->searchScores('notebook');

        $this->setRequestSite($this->createSite('hybrid-without-aim', 1, [FeatureSettings::HYBRID => true]));

        self::assertCount(2, $keywordResults);
        self::assertSame($keywordResults, $this->searchScores('notebook'));
    }
}
