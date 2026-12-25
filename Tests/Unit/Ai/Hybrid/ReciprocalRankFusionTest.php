<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai\Hybrid;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Hybrid\ReciprocalRankFusion;

final class ReciprocalRankFusionTest extends UnitTestCase
{
    #[Test]
    public function recordsInBothListsComeFirst(): void
    {
        self::assertSame([3, 1, 4, 2], ReciprocalRankFusion::fuse([1, 2, 3], [4, 3]));
    }

    #[Test]
    public function tiesKeepTheOrderOfTheEarlierList(): void
    {
        self::assertSame([1, 3, 2, 4], ReciprocalRankFusion::fuse([1, 2], [3, 4]));
    }
}
