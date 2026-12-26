<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use B13\Aim\Ai;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[RequiresMethod(Ai::class, 'embed')]
final class AnswerEndpointLimitTest extends FunctionalTestCase
{
    use AnswerEndpointTrait;

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/aim_probe',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'xima_typo3_kesearch_extended' => [
                'answerProvider' => 'probe-chat:chat-model',
                'answerRequestsPerMinute' => '1',
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAnswerEndpoint();
    }

    #[Test]
    public function answersHaveTheirOwnLimit(): void
    {
        $this->events($this->ask(self::QUESTION));

        self::assertSame([429, 'limitReached'], $this->refusal($this->ask('Where is the notebook guide?')));
        self::assertCount(1, $this->provider->requests);
    }
}
