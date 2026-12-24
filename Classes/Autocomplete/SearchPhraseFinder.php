<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Autocomplete;

use Tpwd\KeSearch\Lib\Db;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds phrases other visitors searched for, from the statistics of ke_search.
 *
 * Search phrases can contain personal data, and the statistics do not know
 * which user group searched. A phrase is therefore only suggested if it was
 * searched on several days and an anonymous visitor finds at least one result
 * for it. ke_search logs every result page as a search, so counting rows would
 * let a single visitor reach the minimum by paging. The searches also have to
 * span the days in time, or one visit around midnight would count twice.
 */
final readonly class SearchPhraseFinder
{
    private const STATISTICS_TABLE = 'tx_kesearch_stat_search';
    private const INDEX_TABLE = 'tx_kesearch_index';
    private const SECONDS_PER_DAY = 86400;
    private const LOWEST_MIN_DAYS = 2;
    private const ANONYMOUS_GROUPS = [0, -1];
    private const DEFAULT_MIN_WORD_LENGTH = 4;

    public function __construct(
        private ConnectionPool $connectionPool,
        private ExtensionConfiguration $extensionConfiguration,
    ) {
    }

    /**
     * @param list<int> $startingPoints
     * @param list<string> $blocklist
     * @return list<string>
     */
    public function find(string $term, array $startingPoints, int $languageId, int $limit, int $minDays, array $blocklist): array
    {
        $phrases = [];
        $pageRepository = $this->createAnonymousPageRepository();
        foreach ($this->findFrequentPhrases($term, $startingPoints, $languageId, $limit, max(self::LOWEST_MIN_DAYS, $minDays)) as $phrase) {
            if ($this->isBlocked($phrase, $blocklist) || !$this->hasPublicResult($phrase, $startingPoints, $languageId, $pageRepository)) {
                continue;
            }
            $phrases[] = $phrase;
            if (count($phrases) === $limit) {
                break;
            }
        }

        return $phrases;
    }

    /**
     * Fetches more phrases than needed, because blocked phrases and phrases
     * without a public result are skipped.
     *
     * @param list<int> $startingPoints
     * @return list<string>
     */
    private function findFrequentPhrases(string $term, array $startingPoints, int $languageId, int $limit, int $minDays): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::STATISTICS_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $tstamp = $queryBuilder->quoteIdentifier('tstamp');

        $phrases = $queryBuilder
            ->select('searchphrase')
            ->addSelectLiteral('COUNT(DISTINCT FLOOR(' . $tstamp . ' / ' . self::SECONDS_PER_DAY . ')) AS days')
            ->from(self::STATISTICS_TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('language', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->like('searchphrase', $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards($term) . '%')),
            )
            ->groupBy('searchphrase')
            ->having(
                $queryBuilder->expr()->gte('days', $queryBuilder->createNamedParameter($minDays, Connection::PARAM_INT)),
                'MAX(' . $tstamp . ') - MIN(' . $tstamp . ') >= ' . $queryBuilder->createNamedParameter(($minDays - 1) * self::SECONDS_PER_DAY, Connection::PARAM_INT),
            )
            ->orderBy('days', 'DESC')
            ->addOrderBy('searchphrase')
            ->setMaxResults($limit * 4)
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map(strval(...), $phrases);
    }

    /**
     * @param list<string> $blocklist
     */
    private function isBlocked(string $phrase, array $blocklist): bool
    {
        foreach ($blocklist as $entry) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($entry, '/') . '(?![\p{L}\p{N}])/iu', $phrase) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Builds the boolean query of ke_search with partial words, but every word
     * is required. Words below the minimum length of ke_search are skipped like
     * in its search, they are not in the FULLTEXT index anyway.
     *
     * @param list<int> $startingPoints
     */
    private function hasPublicResult(string $phrase, array $startingPoints, int $languageId, PageRepository $pageRepository): bool
    {
        $minWordLength = $this->getMinWordLength();
        $words = preg_split('/[^\p{L}\p{N}_]+/u', $phrase, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, static fn (string $word): bool => mb_strlen($word) >= $minWordLength);
        if ($words === []) {
            return false;
        }
        $booleanQuery = implode(' ', array_map(static fn (string $word): string => '+' . $word . '*', $words));

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $matchColumns = implode(',', array_map($queryBuilder->quoteIdentifier(...), explode(',', Db::DEFAULT_MATCH_COLUMS)));

        return $queryBuilder
            ->select('uid')
            ->from(self::INDEX_TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('language', $queryBuilder->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
                'MATCH (' . $matchColumns . ') AGAINST (' . $queryBuilder->createNamedParameter($booleanQuery) . ' IN BOOLEAN MODE)',
                ...array_values($pageRepository->getDefaultConstraints(self::INDEX_TABLE)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne() !== false;
    }

    private function getMinWordLength(): int
    {
        $configuration = $this->extensionConfiguration->get('ke_search');

        return (int)(is_array($configuration) ? ($configuration['searchWordLength'] ?? self::DEFAULT_MIN_WORD_LENGTH) : self::DEFAULT_MIN_WORD_LENGTH);
    }

    private function createAnonymousPageRepository(): PageRepository
    {
        $context = new Context();
        $context->setAspect('frontend.user', new UserAspect(null, self::ANONYMOUS_GROUPS));

        return GeneralUtility::makeInstance(PageRepository::class, $context);
    }
}
