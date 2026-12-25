<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;

final class UnavailableEmbeddingProviderTest extends UnitTestCase
{
    #[Test]
    public function reportsTheDefaultsOfAMissingConfiguration(): void
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException(new ExtensionConfigurationPathDoesNotExistException());
        $provider = new UnavailableEmbeddingProvider(new EmbeddingConfiguration($extensionConfiguration));

        self::assertSame('embeddinggemma', $provider->model());
        self::assertSame(768, $provider->dimensions());
    }

    #[Test]
    public function aBatchFailsWithAHintToInstallAim(): void
    {
        $provider = new UnavailableEmbeddingProvider(new EmbeddingConfiguration(self::createStub(ExtensionConfiguration::class)));

        $this->expectException(EmbeddingFailedException::class);
        $this->expectExceptionCode(1798190001);

        $provider->embedBatch(['text']);
    }
}
