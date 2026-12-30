<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Autocomplete;

use Tpwd\KeSearch\Lib\Db;
use Tpwd\KeSearch\Lib\SearchHelper;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Statistics\FrequentPhraseQuery;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtection;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymExpander;
use Xima\XimaTypo3KesearchExtended\WordParts\WordParts;
use Xima\XimaTypo3KesearchExtended\WordParts\WordPartsConfiguration;

/**
 * Finds phrases other visitors searched for, from the statistics of ke_search.
 *
 * Search phrases can contain personal data, and the statistics do not know
 * which user group searched. A phrase is therefore only suggested if it was
 * searched on several days and an anonymous visitor finds at least one result
 * for it. Page records that may hold restricted content do not count, see
 * PageProtection.
 *
 * @internal
 */
final readonly class SearchPhraseFinder
{
    private const INDEX_TABLE = 'tx_kesearch_index';
    private const ANONYMOUS_GROUPS = [0, -1];
    private const DEFAULT_MIN_WORD_LENGTH = 4;

    public function __construct(
        private ConnectionPool $connectionPool,
        private ExtensionConfiguration $extensionConfiguration,
        private FrequentPhraseQuery $frequentPhraseQuery,
        private FeatureSettings $featureSettings,
        private IndexSchema $indexSchema,
        private WordPartsConfiguration $wordPartsConfiguration,
        private PageProtection $pageProtection,
    ) {
    }

    /**
     * @param list<int> $startingPoints
     * @param list<string> $blocklist
     * @return list<string>
     */
    public function find(string $term, array $startingPoints, int $languageId, int $limit, int $minDays, array $blocklist): array
    {
        $queryBuilder = $this->createPhraseQuery($startingPoints, $languageId, $minDays);
        // More phrases than needed, because blocked ones and ones without a public result are skipped.
        $queryBuilder
            ->andWhere(
                $queryBuilder->expr()->like(
                    FrequentPhraseQuery::ALIAS . '.searchphrase',
                    $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards($term) . '%')
                ),
            )
            ->setMaxResults($limit * 4);

        $phrases = [];
        foreach ($this->filterSuggestable($queryBuilder, $startingPoints, $languageId, $blocklist) as $row) {
            $phrases[] = $row['phrase'];
            if (count($phrases) === $limit) {
                break;
            }
        }

        return $phrases;
    }

    /**
     * Every phrase find() can suggest, the most often searched days first.
     *
     * @param list<int> $startingPoints
     * @param list<string> $blocklist
     * @return iterable<array{phrase: string, pid: int}> pid is a starting point the phrase was searched on
     */
    public function findAll(array $startingPoints, int $languageId, int $minDays, array $blocklist): iterable
    {
        $queryBuilder = $this->createPhraseQuery($startingPoints, $languageId, $minDays);
        $queryBuilder->addSelectLiteral('MIN(' . $queryBuilder->quoteIdentifier(FrequentPhraseQuery::ALIAS . '.pid') . ') AS pid');

        return $this->filterSuggestable($queryBuilder, $startingPoints, $languageId, $blocklist);
    }

    /**
     * @param list<int> $startingPoints
     */
    private function createPhraseQuery(array $startingPoints, int $languageId, int $minDays): QueryBuilder
    {
        return $this->frequentPhraseQuery->create($startingPoints, $languageId, $minDays)
            ->addOrderBy(FrequentPhraseQuery::ALIAS . '.searchphrase');
    }

    /**
     * @param list<int> $startingPoints
     * @param list<string> $blocklist
     * @return iterable<array{phrase: string, pid: int}>
     */
    private function filterSuggestable(QueryBuilder $queryBuilder, array $startingPoints, int $languageId, array $blocklist): iterable
    {
        $publicConstraints = $this->publicConstraints();
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $row) {
            $phrase = (string)$row['searchphrase'];
            if ($this->isBlocked($phrase, $blocklist) || !$this->hasPublicResult($phrase, $startingPoints, $languageId, $publicConstraints)) {
                continue;
            }
            yield ['phrase' => $phrase, 'pid' => (int)($row['pid'] ?? 0)];
        }
    }

    /**
     * @param list<string> $blocklist
     */
    public function isBlocked(string $phrase, array $blocklist): bool
    {
        foreach ($blocklist as $entry) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($entry, '/') . '(?![\p{L}\p{N}])/iu', $phrase) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a search expanded with this synonym finds something through it.
     *
     * @param list<int> $startingPoints
     */
    public function hasPublicResultForSynonym(string $synonym, Site $site, array $startingPoints, int $languageId): bool
    {
        $booleanQuery = SynonymExpander::toBooleanTerm($synonym, SearchHelper::getExtConf());

        return $booleanQuery !== null && $this->findsPublicRecord($booleanQuery, $startingPoints, $languageId, $this->publicConstraints(), $this->findMatchColumns($site));
    }

    /**
     * The columns a search on the site matches, with its keywords and word parts.
     */
    private function findMatchColumns(Site $site): string
    {
        if ($this->wordPartsConfiguration->isEnabled()) {
            return WordParts::COLUMN;
        }

        return $this->featureSettings->isBoostKeywordsEnabled($site) && $this->indexSchema->hasCombinedIndex()
            ? Db::DEFAULT_MATCH_COLUMS . ',' . RankingField::KEYWORDS
            : Db::DEFAULT_MATCH_COLUMS;
    }

    /**
     * Builds the boolean query of ke_search with partial words, but every word
     * is required. Words below the minimum length of ke_search are skipped like
     * in its search, they are not in the FULLTEXT index anyway.
     *
     * @param list<int> $startingPoints
     * @param list<string|CompositeExpression> $publicConstraints
     */
    private function hasPublicResult(string $phrase, array $startingPoints, int $languageId, array $publicConstraints): bool
    {
        $minWordLength = $this->getMinWordLength();
        $words = preg_split('/[^\p{L}\p{N}_]+/u', $phrase, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, static fn (string $word): bool => mb_strlen($word) >= $minWordLength);
        if ($words === []) {
            return false;
        }
        $booleanQuery = implode(' ', array_map(static fn (string $word): string => '+' . $word . '*', $words));

        return $this->findsPublicRecord($booleanQuery, $startingPoints, $languageId, $publicConstraints);
    }

    /**
     * @param list<int> $startingPoints
     * @param list<string|CompositeExpression> $publicConstraints
     */
    private function findsPublicRecord(string $booleanQuery, array $startingPoints, int $languageId, array $publicConstraints, string $columns = Db::DEFAULT_MATCH_COLUMS): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $matchColumns = implode(',', array_map($queryBuilder->quoteIdentifier(...), explode(',', $columns)));

        return $queryBuilder
            ->select('uid')
            ->from(self::INDEX_TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('language', $queryBuilder->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
                'MATCH (' . $matchColumns . ') AGAINST (' . $queryBuilder->createNamedParameter($booleanQuery) . ' IN BOOLEAN MODE)',
                ...$publicConstraints,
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

    /**
     * @return list<string|CompositeExpression> SQL conditions of the index records whose text every visitor may see now
     */
    private function publicConstraints(): array
    {
        $context = new Context();
        $context->setAspect('frontend.user', new UserAspect(null, self::ANONYMOUS_GROUPS));

        return [
            PageProtection::condition($this->pageProtection->read()),
            ...array_values(GeneralUtility::makeInstance(PageRepository::class, $context)->getDefaultConstraints(self::INDEX_TABLE)),
        ];
    }
}
