<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Query;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\AddToScoreModifier;

final class ScoreModifierOrderTest extends FunctionalTestCase
{
    use SearchIndexTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/score_probe',
    ];

    #[Test]
    public function modifierWithHigherPriorityRunsBeforeTheRankingFactor(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
        $plainScores = $this->withoutExtension(fn (): array => $this->searchScores('notebook'));
        $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', [RankingField::FACTOR => '10.00'], ['uid' => 2]);

        $scores = $this->searchScores('notebook');

        self::assertEqualsWithDelta(
            ($plainScores['Shoulder bag'] + AddToScoreModifier::ADDEND) * 10,
            $scores['Shoulder bag'],
            0.0001
        );
    }
}
