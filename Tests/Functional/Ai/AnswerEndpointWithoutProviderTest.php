<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use B13\Aim\Ai;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[RequiresMethod(Ai::class, 'embed')]
final class AnswerEndpointWithoutProviderTest extends FunctionalTestCase
{
    use AnswerEndpointTrait;

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/aim_probe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAnswerEndpoint();
    }

    #[Test]
    public function withoutAChosenProviderNoProviderIsAsked(): void
    {
        self::assertSame([503, 'noProvider'], $this->refusal($this->ask(self::QUESTION)));
        self::assertSame([], $this->provider->requests);
    }
}
