<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorQueryEmbedder;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseEmbeddingsCommand;

/**
 * Runs with b13/aim missing or installed but not loaded, depending on the Composer setup.
 */
final class WithoutAimTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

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
    public function visitorQueriesGetNoEmbeddingAndNoError(): void
    {
        $request = new ServerRequest('https://example.com/search', 'GET', null, [], ['REMOTE_ADDR' => '203.0.113.7']);

        self::assertNull($this->get(VisitorQueryEmbedder::class)->embed('text', $request));
    }
}
