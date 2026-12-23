<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Query;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Domain\Search\SearchContextInterface;
use Tpwd\KeSearch\Lib\Db;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface;
use Xima\XimaTypo3KesearchExtended\Query\SearchQueryHook;

final class SearchQueryHookTest extends UnitTestCase
{
    private const SCORE = "MATCH (title,content,hidden_content) AGAINST ('notebook')"
        . "+ (1 * MATCH (tx_kesearch_index.title) AGAINST ('notebook'))";

    /**
     * The SELECT that Db::getFields() builds for a search word.
     */
    private const FIELDS = 'SQL_CALC_FOUND_ROWS tx_kesearch_index.*, ' . self::SCORE . ' AS score';

    #[Test]
    public function modifiersChangeTheScoreInTheirOrder(): void
    {
        $hook = new SearchQueryHook(
            [$this->modifier('(%s) + 1'), $this->modifier('(%s) * 2')],
            self::createStub(LoggerInterface::class)
        );

        $queryParts = $hook->getQueryParts(['SELECT' => self::FIELDS], $this->db('notebook', self::FIELDS), "'notebook'");

        self::assertSame(
            'SQL_CALC_FOUND_ROWS tx_kesearch_index.*, ((' . self::SCORE . ') + 1) * 2 AS score',
            $queryParts['SELECT']
        );
    }

    #[Test]
    public function changesTheScoreWhenAnotherHookAppendedAColumn(): void
    {
        $hook = new SearchQueryHook([$this->modifier('(%s) * 2')], self::createStub(LoggerInterface::class));

        $queryParts = $hook->getQueryParts(
            ['SELECT' => self::FIELDS . ', tx_kesearch_index.uid AS appended_column'],
            $this->db('notebook', self::FIELDS),
            "'notebook'"
        );

        self::assertSame(
            'SQL_CALC_FOUND_ROWS tx_kesearch_index.*, (' . self::SCORE . ') * 2 AS score, tx_kesearch_index.uid AS appended_column',
            $queryParts['SELECT']
        );
    }

    #[Test]
    public function unknownQueryStaysUnchangedAndLogsOneWarningPerRequest(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $hook = new SearchQueryHook([$this->modifier('(%s) * 2')], $logger);
        $queryParts = ['SELECT' => 'SQL_CALC_FOUND_ROWS tx_kesearch_index.*, 1 AS relevance', 'WHERE' => '1=1'];

        $searchQueryParts = $hook->getQueryParts($queryParts, $this->db('notebook', self::FIELDS), "'notebook'");
        $facetQueryParts = $hook->getQueryParts($queryParts, $this->db('notebook', self::FIELDS), "'notebook'");

        self::assertSame($queryParts, $searchQueryParts);
        self::assertSame($queryParts, $facetQueryParts);
    }

    #[Test]
    public function renamedScoreStaysUnchangedAndLogsAWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $hook = new SearchQueryHook([$this->modifier('(%s) * 2')], $logger);
        $select = self::FIELDS . '_original, 1 AS score';

        $queryParts = $hook->getQueryParts(['SELECT' => $select], $this->db('notebook', self::FIELDS), "'notebook'");

        self::assertSame(['SELECT' => $select], $queryParts);
    }

    #[Test]
    public function unknownScoreExpressionStaysUnchangedAndLogsAWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $hook = new SearchQueryHook([$this->modifier('(%s) * 2')], $logger);
        $fields = 'SQL_CALC_FOUND_ROWS tx_kesearch_index.*, ' . self::SCORE . ' AS relevance';

        $queryParts = $hook->getQueryParts(['SELECT' => $fields], $this->db('notebook', $fields), "'notebook'");

        self::assertSame(['SELECT' => $fields], $queryParts);
    }

    #[Test]
    public function queryWithoutSearchWordStaysUnchangedWithoutWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());
        $hook = new SearchQueryHook([$this->modifier('(%s) * 2')], $logger);
        $fields = 'SQL_CALC_FOUND_ROWS tx_kesearch_index.*';

        $queryParts = $hook->getQueryParts(['SELECT' => $fields], $this->db('', $fields), "''");

        self::assertSame(['SELECT' => $fields], $queryParts);
    }

    private function modifier(string $format): ScoreModifierInterface
    {
        return new class($format) implements ScoreModifierInterface {
            public function __construct(private readonly string $format)
            {
            }

            public function modifyScore(string $scoreExpression, string $searchwordQuoted): string
            {
                return sprintf($this->format, $scoreExpression);
            }

            public static function getDefaultPriority(): int
            {
                return 0;
            }
        };
    }

    private function db(string $searchWord, string $fields): Db
    {
        $searchContext = self::createStub(SearchContextInterface::class);
        $searchContext->method('getSword')->willReturn($searchWord);
        $db = self::createStub(Db::class);
        $db->method('getFields')->willReturn($fields);
        $db->searchContext = $searchContext;

        return $db;
    }
}
