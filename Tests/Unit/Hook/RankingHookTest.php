<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Hook;

use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Lib\Db;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Hook\RankingHook;

final class RankingHookTest extends UnitTestCase
{
    /**
     * The SELECT that Db::getFields() builds for a search word.
     */
    private const SELECT_WITH_SCORE = 'SQL_CALC_FOUND_ROWS tx_kesearch_index.*, '
        . "MATCH (title,content,hidden_content) AGAINST ('notebook')"
        . "+ (1 * MATCH (tx_kesearch_index.title) AGAINST ('notebook')) AS score";

    #[Test]
    public function registersTheFactorAsAdditionalField(): void
    {
        $additionalFields = ['existing'];

        (new RankingHook())->registerAdditionalFields($additionalFields);

        self::assertSame(['existing', 'tx_ximatypo3kesearchextended_ranking'], $additionalFields);
    }

    #[Test]
    public function multipliesTheWholeScoreExpressionWithTheFactor(): void
    {
        $queryParts = (new RankingHook())->getQueryParts(['SELECT' => self::SELECT_WITH_SCORE], self::createStub(Db::class), "'notebook'");

        self::assertSame(
            'SQL_CALC_FOUND_ROWS tx_kesearch_index.*, '
            . "(MATCH (title,content,hidden_content) AGAINST ('notebook')"
            . "+ (1 * MATCH (tx_kesearch_index.title) AGAINST ('notebook')))"
            . ' * tx_kesearch_index.tx_ximatypo3kesearchextended_ranking AS score',
            $queryParts['SELECT']
        );
    }

    #[Test]
    public function leavesAQueryWithoutSearchWordUnchanged(): void
    {
        $select = 'SQL_CALC_FOUND_ROWS tx_kesearch_index.*';

        $queryParts = (new RankingHook())->getQueryParts(['SELECT' => $select], self::createStub(Db::class), "''");

        self::assertSame($select, $queryParts['SELECT']);
    }
}
