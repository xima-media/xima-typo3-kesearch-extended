<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use B13\Aim\Ai;
use B13\Aim\Exception\ProviderNotFoundException;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;

#[RequiresMethod(Ai::class, 'embed')]
final class WithAimTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'typo3/cms-backend',
    ];

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function embeddingsUseAim(): void
    {
        self::assertInstanceOf(AimEmbeddingProvider::class, $this->get(EmbeddingProviderInterface::class));
    }

    #[Test]
    public function withoutAnAimProviderEmbeddingsFail(): void
    {
        try {
            $this->get(EmbeddingProviderInterface::class)->embed('text');
            self::fail('Embedding without an AiM provider succeeded.');
        } catch (EmbeddingFailedException $exception) {
            self::assertSame(1798190006, $exception->getCode());
            self::assertInstanceOf(ProviderNotFoundException::class, $exception->getPrevious());
        }
    }
}
