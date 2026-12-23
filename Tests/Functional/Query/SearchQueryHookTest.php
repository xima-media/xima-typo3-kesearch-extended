<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Query;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\AppendColumnHook;

/**
 * Contract with ke_search: the extension only weights the score that
 * ke_search calculates. If an update of ke_search breaks this assumption,
 * these tests fail.
 */
final class SearchQueryHookTest extends FunctionalTestCase
{
    use SearchIndexTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
    }

    /**
     * @return array<string, array{list<class-string>}>
     */
    public static function otherHooksDataProvider(): array
    {
        return [
            'no other hook' => [[]],
            'other hook appends a column' => [[AppendColumnHook::class]],
        ];
    }

    /**
     * @param list<class-string> $otherHooks
     */
    #[Test]
    #[DataProvider('otherHooksDataProvider')]
    public function neutralFactorKeepsOrderAndScoreOfKeSearch(array $otherHooks): void
    {
        array_map($this->registerHookBeforeExtension(...), $otherHooks);

        $plainScores = $this->withoutExtension(fn (): array => $this->searchScores('notebook'));

        self::assertCount(2, $plainScores);
        self::assertSame($plainScores, $this->searchScores('notebook'));
    }

    /**
     * @param list<class-string> $otherHooks
     */
    #[Test]
    #[DataProvider('otherHooksDataProvider')]
    public function scoreIsTheScoreOfKeSearchTimesTheFactor(array $otherHooks): void
    {
        array_map($this->registerHookBeforeExtension(...), $otherHooks);
        $plainScores = $this->withoutExtension(fn (): array => $this->searchScores('notebook'));
        $this->setFactor(2, '10.00');

        $scores = $this->searchScores('notebook');

        self::assertSame(['Shoulder bag', 'Notebook fair'], array_keys($scores));
        self::assertEqualsWithDelta($plainScores['Shoulder bag'] * 10, $scores['Shoulder bag'], 0.0001);
        self::assertEqualsWithDelta($plainScores['Notebook fair'], $scores['Notebook fair'], 0.0001);
    }

    #[Test]
    public function factorKeepsFacetCountsOfKeSearch(): void
    {
        $plainCounts = [
            'notebook' => $this->withoutExtension(fn (): array => $this->tagCounts('notebook')),
            'no search word' => $this->withoutExtension(fn (): array => $this->tagCounts('')),
        ];
        $this->setFactor(2, '10.00');

        self::assertSame(['event' => 1, 'product' => 1], $plainCounts['notebook']);
        self::assertSame($plainCounts['notebook'], $this->tagCounts('notebook'));
        self::assertSame($plainCounts['no search word'], $this->tagCounts(''));
    }

    #[Test]
    public function factorKeepsResultsWithoutSearchWord(): void
    {
        $plainScores = $this->withoutExtension(fn (): array => $this->searchScores(''));
        $this->setFactor(2, '10.00');

        self::assertSame(['Imprint', 'Delivery', 'Contact', 'Library', 'Shoulder bag', 'Notebook fair'], array_keys($plainScores));
        self::assertSame($plainScores, $this->searchScores(''));
    }

    private function setFactor(int $indexUid, string $factor): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', [RankingField::FACTOR => $factor], ['uid' => $indexUid]);
    }
}
