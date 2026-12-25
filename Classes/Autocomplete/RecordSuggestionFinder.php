<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Autocomplete;

use Psr\Http\Message\ServerRequestInterface;
use Tpwd\KeSearch\Lib\SearchHelper;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Finds index records by the start of their title or of a word in it.
 *
 * Starting points, language and the enable fields restrict the rows like in
 * the search of ke_search, and the links are built from the same link
 * configuration as its result list.
 */
final readonly class RecordSuggestionFinder
{
    private const TABLE = 'tx_kesearch_index';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param list<int> $startingPoints
     * @return list<RecordSuggestion>
     */
    public function find(string $term, array $startingPoints, int $languageId, int $limit, ServerRequestInterface $request): array
    {
        return $this->addSuggestions([], $this->findRows($term, $startingPoints, $languageId, $limit), $limit, $request);
    }

    /**
     * Appends the given records in the given order, skipping titles already suggested.
     *
     * @param list<RecordSuggestion> $suggestions
     * @param list<int> $uids
     * @param list<int> $startingPoints
     * @return list<RecordSuggestion>
     */
    public function addRecords(array $suggestions, array $uids, array $startingPoints, int $languageId, int $limit, ServerRequestInterface $request): array
    {
        if ($uids === []) {
            return $suggestions;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $rowsByUid = array_column(
            $queryBuilder
                ->select('uid', 'title', 'type', 'targetpid', 'params', 'orig_uid', 'directory')
                ->from(self::TABLE)
                ->where(
                    $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
                    $this->visibilityCondition($startingPoints, $languageId),
                )
                ->executeQuery()
                ->fetchAllAssociative(),
            null,
            'uid',
        );
        $rows = array_values(array_filter(array_map(static fn (int $uid): ?array => $rowsByUid[$uid] ?? null, $uids)));

        return $this->addSuggestions($suggestions, $rows, $limit, $request);
    }

    /**
     * The records a visitor may find from these starting points in this language, as
     * literal SQL for queries that cannot take parameters.
     *
     * @param list<int> $startingPoints
     */
    public function visibilityCondition(array $startingPoints, int $languageId): string
    {
        $expressionBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE)->expr();

        return (string)$expressionBuilder->and(
            $expressionBuilder->in(self::TABLE . '.pid', array_map(intval(...), $startingPoints)),
            $expressionBuilder->in(self::TABLE . '.language', [$languageId, -1]),
            ...array_values(GeneralUtility::makeInstance(PageRepository::class)->getDefaultConstraints(self::TABLE)),
        );
    }

    /**
     * @param list<RecordSuggestion> $suggestions
     * @param list<array<string, mixed>> $rows
     * @return list<RecordSuggestion>
     */
    private function addSuggestions(array $suggestions, array $rows, int $limit, ServerRequestInterface $request): array
    {
        $titles = array_fill_keys(array_map(static fn (RecordSuggestion $suggestion): string => mb_strtolower($suggestion->title), $suggestions), true);
        foreach ($rows as $row) {
            if (count($suggestions) >= $limit) {
                break;
            }
            $title = trim((string)$row['title']);
            $titleKey = mb_strtolower($title);
            if ($title === '' || isset($titles[$titleKey])) {
                continue;
            }
            $url = $this->buildUrl($row, $request);
            if ($url === '') {
                continue;
            }
            $titles[$titleKey] = true;
            $suggestions[] = new RecordSuggestion($title, (string)$row['type'], $url);
        }

        return $suggestions;
    }

    /**
     * Fetches more rows than needed, because duplicate titles and rows without
     * a link are skipped.
     *
     * @param list<int> $startingPoints
     * @return list<array<string, mixed>>
     */
    private function findRows(string $term, array $startingPoints, int $languageId, int $limit): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $escapedTerm = $queryBuilder->escapeLikeWildcards($term);

        return $queryBuilder
            ->select('uid', 'title', 'type', 'targetpid', 'params', 'orig_uid', 'directory')
            ->addSelectLiteral('CHAR_LENGTH(' . $queryBuilder->quoteIdentifier('title') . ') AS title_length')
            ->from(self::TABLE)
            ->where(
                $this->visibilityCondition($startingPoints, $languageId),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->like('title', $queryBuilder->createNamedParameter($escapedTerm . '%')),
                    $queryBuilder->expr()->like('title', $queryBuilder->createNamedParameter('% ' . $escapedTerm . '%')),
                ),
            )
            ->orderBy('title_length')
            ->addOrderBy('uid')
            ->setMaxResults($limit * 4)
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function buildUrl(array $row, ServerRequestInterface $request): string
    {
        $linkConfiguration = SearchHelper::getResultLinkConfiguration($row);
        if ((string)($linkConfiguration['parameter'] ?? '') === '') {
            return '';
        }
        $linkConfiguration['forceAbsoluteUrl'] = true;

        $contentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($request);

        return $contentObjectRenderer->typoLink_URL($linkConfiguration);
    }
}
