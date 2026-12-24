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
        $suggestions = [];
        $titles = [];
        foreach ($this->findRows($term, $startingPoints, $languageId, $limit) as $row) {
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
            if (count($suggestions) === $limit) {
                break;
            }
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
        $constraints = GeneralUtility::makeInstance(PageRepository::class)->getDefaultConstraints(self::TABLE);

        return $queryBuilder
            ->select('uid', 'title', 'type', 'targetpid', 'params', 'orig_uid', 'directory')
            ->addSelectLiteral('CHAR_LENGTH(' . $queryBuilder->quoteIdentifier('title') . ') AS title_length')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('language', $queryBuilder->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->like('title', $queryBuilder->createNamedParameter($escapedTerm . '%')),
                    $queryBuilder->expr()->like('title', $queryBuilder->createNamedParameter('% ' . $escapedTerm . '%')),
                ),
                ...array_values($constraints),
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
