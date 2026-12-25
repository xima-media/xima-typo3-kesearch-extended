<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorQueryEmbedder;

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
    public function visitorQueriesGetNoEmbeddingAndNoError(): void
    {
        $request = new ServerRequest('https://example.com/search', 'GET', null, [], ['REMOTE_ADDR' => '203.0.113.7']);

        self::assertNull($this->get(VisitorQueryEmbedder::class)->embed('text', $request));
    }
}
