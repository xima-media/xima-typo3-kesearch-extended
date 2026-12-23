<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ranking;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingFactorModifier;

final class RankingFactorModifierTest extends UnitTestCase
{
    #[Test]
    public function multipliesTheWholeScoreWithTheFactor(): void
    {
        self::assertSame(
            '(MATCH (title) AGAINST (\'notebook\') + 1) * tx_kesearch_index.tx_ximatypo3kesearchextended_ranking',
            (new RankingFactorModifier(new FeatureSettings()))->modifyScore('MATCH (title) AGAINST (\'notebook\') + 1', "'notebook'")
        );
    }
}
