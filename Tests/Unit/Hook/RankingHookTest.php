<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Hook;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Hook\RankingHook;

final class RankingHookTest extends UnitTestCase
{
    #[Test]
    public function registersTheFactorAsAdditionalField(): void
    {
        $additionalFields = ['existing'];

        (new RankingHook())->registerAdditionalFields($additionalFields);

        self::assertSame(['existing', 'tx_ximatypo3kesearchextended_ranking'], $additionalFields);
    }
}
