<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\WordParts;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Lib\Db;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Lets the search find words by their parts and keeps the results that
 * ke_search finds on its own above them.
 *
 * The WHERE matches the word parts alone, because MySQL cannot use two
 * FULLTEXT indexes for one condition, and an OR of both scans the whole table.
 * The facets reuse that WHERE and count the same results. The parts only hold
 * the default match columns of ke_search plus the keywords, so other match
 * columns leave the query as it is.
 */
final class WordPartsQuery
{
    /**
     * Far above any score of ke_search, even with the keywords boost and the
     * highest ranking factor of 999.99, so the matches ke_search finds on its
     * own always come first.
     */
    public const BEGINNING_MATCH_SCORE = 1000000000;

    private const TABLE = 'tx_kesearch_index';

    private const KNOWN_MATCH_COLUMNS = [Db::DEFAULT_MATCH_COLUMS, Db::DEFAULT_MATCH_COLUMS . ',' . RankingField::KEYWORDS];

    private bool $hasLoggedWarning = false;

    public function __construct(
        private readonly WordPartsConfiguration $configuration,
        private readonly ConnectionPool $connectionPool,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Runs after the score modifiers, so the lift is the same for every
     * result that ke_search finds on its own and keeps their order.
     *
     * @param string $rankingScoreExpression the score after the score modifiers
     * @param string $scoreExpression the score of ke_search, which starts with the match of its search columns
     */
    public function rankBeginningMatchesFirst(string $rankingScoreExpression, Db $db, string $scoreExpression, string $where): string
    {
        $nativeMatch = $this->findNativeMatch($scoreExpression, $db, $where);
        if ($nativeMatch === null) {
            return $rankingScoreExpression;
        }

        return sprintf('IF(%s > 0, %d, 0) + (%s)', $nativeMatch, self::BEGINNING_MATCH_SCORE, $rankingScoreExpression);
    }

    /**
     * @param array<string, mixed> $queryParts
     * @param string $scoreExpression the score of ke_search, which starts with the match of its search columns
     * @param string $where the WHERE that the score was ranked for
     * @return array<string, mixed>
     */
    public function findMatchesInsideWords(array $queryParts, Db $db, string $scoreExpression, string $where): array
    {
        $nativeMatch = $this->findNativeMatch($scoreExpression, $db, $where);
        $position = $nativeMatch === null ? false : strpos((string)($queryParts['WHERE'] ?? ''), $nativeMatch);
        if ($nativeMatch === null || $position === false) {
            return $queryParts;
        }

        $queryParts['WHERE'] = substr_replace(
            (string)$queryParts['WHERE'],
            sprintf('MATCH (%s.%s) AGAINST (%s IN BOOLEAN MODE)', self::TABLE, WordParts::COLUMN, $this->quotedWordsAgainst($db)),
            $position,
            strlen($nativeMatch)
        );

        return $queryParts;
    }

    /**
     * Rebuilds the condition of Db::getWhere() for the search words, as long as
     * the word parts can replace it.
     */
    private function findNativeMatch(string $scoreExpression, Db $db, string $where): ?string
    {
        if ($db->searchContext->getWordsAgainst() === '' || !$this->configuration->isEnabled()) {
            return null;
        }

        $matchColumns = preg_match('/^MATCH \(([^()]+)\) AGAINST \(/', $scoreExpression, $matches) === 1 ? $matches[1] : '';
        $nativeMatch = sprintf('MATCH (%s) AGAINST (%s IN BOOLEAN MODE)', $matchColumns, $this->quotedWordsAgainst($db));
        if (!in_array($matchColumns, self::KNOWN_MATCH_COLUMNS, true) || !str_contains($where, $nativeMatch)) {
            $this->logWarningOnce('The ke_search query has unknown match columns or no known condition for the search words, word parts are not searched.');

            return null;
        }

        $searchesKeywords = $matchColumns !== Db::DEFAULT_MATCH_COLUMS;
        foreach (GeneralUtility::intExplode(',', $db->searchContext->getStartingPoints(), true) as $storagePid) {
            if ($this->configuration->includesKeywords($storagePid) !== $searchesKeywords) {
                $this->logWarningOnce(
                    'The word parts of storage folder {pid} follow another keywords boost than this search, word parts are not searched.',
                    ['pid' => $storagePid]
                );

                return null;
            }
        }

        return $nativeMatch;
    }

    private function quotedWordsAgainst(Db $db): string
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE)->quote($db->searchContext->getWordsAgainst());
    }

    /**
     * @param array<string, int> $context
     */
    private function logWarningOnce(string $message, array $context = []): void
    {
        if ($this->hasLoggedWarning) {
            return;
        }
        $this->hasLoggedWarning = true;
        $this->logger->warning($message, $context);
    }
}
