<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\Export;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;
use Xima\XimaTypo3KesearchExtended\Query\ResultUrlBuilder;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtection;

/**
 * Lists the index records of a site that an anonymous visitor finds, page by
 * page: in the starting points of the export that lie inside the site, in a
 * language of the site or in all languages, without user group and within
 * their start and end time. The user groups of the request do not count. Page
 * records that may hold restricted content are left out, see PageProtection.
 *
 * Only the documented fields leave the site, never the hidden content, tags
 * or user groups. The id identifies a record across indexing runs, because
 * the uid of an index row changes when ke_search stores it again.
 *
 * Pages continue after the uid of the last record instead of an offset: rows
 * that an indexing run of the site removes meanwhile do not shift the records
 * of later pages, which a consumer would otherwise miss and delete.
 *
 * @phpstan-type Document array{id: string, url: ?string, title: string, content: string, abstract: string, locale: ?string, sortdate: int, starttime: int, endtime: int}
 * @phpstan-type Response array{total: int, revision: string, documents: list<Document>, next: ?int}
 *
 * @internal
 */
final readonly class IndexExport
{
    public const DOCUMENTS_PER_PAGE = 50;

    private const INDEX_TABLE = 'tx_kesearch_index';

    private const ALL_LANGUAGES = -1;

    public function __construct(
        private FeatureSettings $featureSettings,
        private SiteStartingPoints $siteStartingPoints,
        private ConnectionPool $connectionPool,
        private Context $context,
        private ResultUrlBuilder $resultUrlBuilder,
        private PageProtection $pageProtection,
    ) {
    }

    /**
     * @param int $after the value of next of the previous page, 0 for the first page
     * @return ?Response null while the index of the starting points changes
     */
    public function export(Site $site, int $after, ServerRequestInterface $request): ?array
    {
        $startingPoints = $this->siteStartingPoints->inside($site, $this->featureSettings->getExportStartingPoints($site));
        if ($startingPoints === []) {
            return ['total' => 0, 'revision' => '', 'documents' => [], 'next' => null];
        }
        $languages = [];
        foreach ($site->getLanguages() as $language) {
            $languages[$language->getLanguageId()] = $language;
        }

        $revision = $this->revision($startingPoints);
        // After the revision: a run that starts to write restricted content from here on changes it.
        $protectionCondition = PageProtection::condition($this->pageProtection->read());
        $total = (int)$this->publicRows($startingPoints, array_keys($languages), $protectionCondition)
            ->count('uid')
            ->executeQuery()
            ->fetchOne();
        $queryBuilder = $this->publicRows($startingPoints, array_keys($languages), $protectionCondition);
        $rows = $queryBuilder
            ->select('uid', 'pid', 'type', 'targetpid', 'params', 'orig_uid', 'orig_pid', 'hash', 'directory', 'language', 'title', 'content', 'abstract', 'sortdate', 'starttime', 'endtime')
            ->andWhere($queryBuilder->expr()->gt('uid', $queryBuilder->createNamedParameter($after, Connection::PARAM_INT)))
            ->orderBy('uid')
            ->setMaxResults(self::DOCUMENTS_PER_PAGE + 1)
            ->executeQuery()
            ->fetchAllAssociative();
        if ($this->revision($startingPoints) !== $revision) {
            return null;
        }
        $hasNextPage = count($rows) > self::DOCUMENTS_PER_PAGE;
        $documents = [];
        $lastUid = $after;
        foreach (array_slice($rows, 0, self::DOCUMENTS_PER_PAGE) as $row) {
            $documents[] = $this->document($row, $languages[(int)$row['language']] ?? null, $request);
            $lastUid = (int)$row['uid'];
        }

        return [
            'total' => $total,
            'revision' => $revision,
            'documents' => $documents,
            'next' => $hasNextPage ? $lastUid : null,
        ];
    }

    /**
     * ke_search sets the timestamp of every row it stores and deletes old rows
     * at the end of a run. While the site is indexed, the number and the sum of
     * the timestamps of all rows of the starting points change, also when a row
     * read before becomes restricted within the second of the newest row.
     *
     * @param list<int> $startingPoints
     */
    private function revision(array $startingPoints): string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $state = $queryBuilder
            ->selectLiteral('COUNT(*)', 'SUM(tstamp)', 'MAX(tstamp)')
            ->from(self::INDEX_TABLE)
            ->where($queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchNumeric();

        return sha1(implode(':', (array)$state));
    }

    /**
     * @param list<int> $startingPoints
     * @param list<int> $languageIds
     */
    private function publicRows(array $startingPoints, array $languageIds, string $protectionCondition): QueryBuilder
    {
        $accessTime = (int)$this->context->getPropertyFromAspect('date', 'accessTime');
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();

        return $queryBuilder
            ->from(self::INDEX_TABLE)
            ->where(
                $protectionCondition,
                $expr->in('pid', $queryBuilder->createNamedParameter($startingPoints, Connection::PARAM_INT_ARRAY)),
                $expr->in('language', $queryBuilder->createNamedParameter([...$languageIds, self::ALL_LANGUAGES], Connection::PARAM_INT_ARRAY)),
                $expr->in('fe_group', $queryBuilder->createNamedParameter(['', '0'], Connection::PARAM_STR_ARRAY)),
                $expr->lte('starttime', $queryBuilder->createNamedParameter($accessTime, Connection::PARAM_INT)),
                $expr->or(
                    $expr->eq('endtime', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                    $expr->gt('endtime', $queryBuilder->createNamedParameter($accessTime, Connection::PARAM_INT)),
                ),
            );
    }

    /**
     * @param array<string, mixed> $row
     * @param ?SiteLanguage $language null for a record of all languages
     * @return Document
     */
    private function document(array $row, ?SiteLanguage $language, ServerRequestInterface $request): array
    {
        $locale = $language?->getLocale()->getName();
        $url = $this->resultUrlBuilder->build($row, $request, $language?->getLanguageId());

        return [
            'id' => implode(':', [$row['type'], $row['pid'], $row['orig_uid'], $row['orig_pid'], $row['targetpid'], $row['params'], $row['hash'], $row['language']]),
            'url' => $url === '' ? null : $url,
            'title' => (string)$row['title'],
            'content' => (string)$row['content'],
            'abstract' => (string)$row['abstract'],
            'locale' => $locale,
            'sortdate' => (int)$row['sortdate'],
            'starttime' => (int)$row['starttime'],
            'endtime' => (int)$row['endtime'],
        ];
    }
}
