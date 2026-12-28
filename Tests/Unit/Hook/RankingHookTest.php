<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Hook;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Hook\RankingHook;
use Xima\XimaTypo3KesearchExtended\Ranking\FilePageRankings;

final class RankingHookTest extends UnitTestCase
{
    #[Test]
    public function registersTheFactorAndKeywordsAsAdditionalFields(): void
    {
        $additionalFields = ['existing'];

        (new RankingHook(self::createStub(FilePageRankings::class)))->registerAdditionalFields($additionalFields);

        self::assertSame(['existing', 'tx_ximatypo3kesearchextended_ranking', 'tx_ximatypo3kesearchextended_keywords'], $additionalFields);
    }
}
