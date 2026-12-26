<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\WordParts;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Domain\Search\SearchContextInterface;
use Tpwd\KeSearch\Lib\Db;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\WordParts\WordPartsConfiguration;
use Xima\XimaTypo3KesearchExtended\WordParts\WordPartsQuery;

final class WordPartsQueryTest extends UnitTestCase
{
    private const SCORE = "MATCH (title,content,hidden_content) AGAINST ('burg')";

    private const NATIVE_MATCH = "MATCH (title,content,hidden_content) AGAINST ('burg*' IN BOOLEAN MODE)";

    private const WHERE = '1=1 AND ' . self::NATIVE_MATCH . ' AND tx_kesearch_index.pid in (20) ';

    #[Test]
    public function liftsNativeMatchesAndSearchesTheWordParts(): void
    {
        $query = $this->query(self::createStub(LoggerInterface::class));

        self::assertSame(
            'IF(' . self::NATIVE_MATCH . ' > 0, 1000000000, 0) + ((' . self::SCORE . ') * 2)',
            $query->rankBeginningMatchesFirst('(' . self::SCORE . ') * 2', $this->db(), self::SCORE, self::WHERE)
        );
        self::assertSame(
            ['WHERE' => "1=1 AND MATCH (tx_kesearch_index.tx_ximatypo3kesearchextended_wordparts) AGAINST ('burg*' IN BOOLEAN MODE) AND tx_kesearch_index.pid in (20) "],
            $query->findMatchesInsideWords(['WHERE' => self::WHERE], $this->db(), self::SCORE, self::WHERE)
        );
    }

    #[Test]
    public function leavesTheQueryWhenAnotherHookReplacedTheNativeMatch(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $query = $this->query($logger);
        $where = '1=1 AND tx_kesearch_index.pid in (20) ';

        self::assertSame(self::SCORE, $query->rankBeginningMatchesFirst(self::SCORE, $this->db(), self::SCORE, $where));
        self::assertSame(['WHERE' => $where], $query->findMatchesInsideWords(['WHERE' => $where], $this->db(), self::SCORE, $where));
    }

    #[Test]
    public function leavesTheQueryWhenAStorageFolderFollowsAnotherKeywordsBoost(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $query = $this->query($logger, true);

        self::assertSame(self::SCORE, $query->rankBeginningMatchesFirst(self::SCORE, $this->db(), self::SCORE, self::WHERE));
        self::assertSame(['WHERE' => self::WHERE], $query->findMatchesInsideWords(['WHERE' => self::WHERE], $this->db(), self::SCORE, self::WHERE));
    }

    private function query(LoggerInterface $logger, bool $storageFolderIncludesKeywords = false): WordPartsQuery
    {
        $configuration = self::createStub(WordPartsConfiguration::class);
        $configuration->method('isEnabled')->willReturn(true);
        $configuration->method('includesKeywords')->willReturn($storageFolderIncludesKeywords);
        $connection = self::createStub(Connection::class);
        $connection->method('quote')->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $connectionPool = self::createStub(ConnectionPool::class);
        $connectionPool->method('getConnectionForTable')->willReturn($connection);

        return new WordPartsQuery($configuration, $connectionPool, $logger);
    }

    private function db(): Db
    {
        $searchContext = self::createStub(SearchContextInterface::class);
        $searchContext->method('getWordsAgainst')->willReturn('burg*');
        $searchContext->method('getStartingPoints')->willReturn('20');
        $db = self::createStub(Db::class);
        $db->searchContext = $searchContext;

        return $db;
    }
}
