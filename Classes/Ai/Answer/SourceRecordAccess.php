<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Exception\Page\RootLineException;
use TYPO3\CMS\Core\LinkHandling\Exception\UnknownLinkHandlerException;
use TYPO3\CMS\Core\LinkHandling\Exception\UnknownUrnException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Checks an index row live with the frontend restrictions of the visitor:
 * deleted, hidden, start and end time and user groups. This covers the page
 * the row links to with its translation and its parent pages that extend
 * their restrictions to subpages, and the record of content elements and
 * news. A connected translation is only shown together with its record in the
 * default language, so both have to pass.
 *
 * Building the link checks no access: with
 * `config.typolinkLinkAccessRestrictedPages` it links protected pages, and it
 * ignores parent pages.
 *
 * @internal
 */
final readonly class SourceRecordAccess
{
    /**
     * Index record types of ke_search and the table of their records.
     */
    private const TABLES = [
        'page' => 'pages',
        'content' => 'tt_content',
        'news' => 'tx_news_domain_model_news',
    ];

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
        private LinkService $linkService,
    ) {
    }

    public function checksLive(string $type): bool
    {
        return isset(self::TABLES[$type]);
    }

    /**
     * @param array<string, mixed> $row an index row of a type checked live
     */
    public function isVisible(string $type, array $row): bool
    {
        $table = self::TABLES[$type] ?? '';
        $target = $this->targetOf($row);
        if (!isset($GLOBALS['TCA'][$table]) || $target === null || !$this->isPageVisible($target['page'], (int)($row['language'] ?? 0))) {
            return false;
        }

        return match ($type) {
            'page' => true,
            'content' => $this->isRecordVisible($table, $this->contentElementUid($target['fragment']), $target['page']),
            default => $this->isRecordVisible($table, (int)($row['orig_uid'] ?? 0), null),
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array{page: int, fragment: string}|null
     */
    private function targetOf(array $row): ?array
    {
        try {
            $link = $this->linkService->resolve((string)($row['targetpid'] ?? ''));
        } catch (UnknownLinkHandlerException|UnknownUrnException) {
            return null;
        }
        $pageId = $link['pageuid'] ?? null;
        if (($link['type'] ?? '') !== LinkService::TYPE_PAGE || !MathUtility::canBeInterpretedAsInteger($pageId) || (int)$pageId <= 0) {
            return null;
        }

        return ['page' => (int)$pageId, 'fragment' => (string)($link['fragment'] ?? '')];
    }

    /**
     * ke_search links a content element as `<page>#c<uid>` and stores no
     * original uid for it.
     */
    private function contentElementUid(string $fragment): int
    {
        return preg_match('/^c(\d+)$/', $fragment, $matches) === 1 ? (int)$matches[1] : 0;
    }

    /**
     * Like in the frontend, a parent page restricts its subpages only with
     * `extendToSubpages`. A language other than the default needs the
     * translation of the page, which can be hidden or scheduled on its own.
     */
    public function isPageVisible(int $pageId, int $languageId): bool
    {
        $restrictingPages = $this->findRestrictingPages($pageId);
        if ($restrictingPages === []) {
            return false;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->setRestrictions(new FrontendRestrictionContainer($this->context));
        $visiblePages = (int)$queryBuilder
            ->count('uid')
            ->from('pages')
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($restrictingPages, Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchOne();

        return $visiblePages === count($restrictingPages)
            && ($languageId <= 0 || $this->hasVisibleTranslation($pageId, $languageId));
    }

    /**
     * The next scheduled visibility change of the pages that decide whether
     * the page is visible, see isPageVisible().
     */
    public function findNextVisibilityChange(int $pageId, int $languageId): ?int
    {
        $restrictingPages = $this->findRestrictingPages($pageId);
        if ($restrictingPages === []) {
            return null;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $expr = $queryBuilder->expr();
        $pages = $expr->in('uid', $queryBuilder->createNamedParameter($restrictingPages, Connection::PARAM_INT_ARRAY));
        if ($languageId > 0) {
            $pages = $expr->or($pages, $expr->and(
                $expr->eq('l10n_parent', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $expr->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            ));
        }
        $rows = $queryBuilder
            ->select('starttime', 'endtime')
            ->from('pages')
            ->where($pages)
            ->executeQuery()
            ->fetchAllAssociative();
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $nextChange = null;
        foreach ($rows as $row) {
            foreach (['starttime', 'endtime'] as $field) {
                $timestamp = (int)$row[$field];
                if ($timestamp > $now) {
                    $nextChange = $nextChange === null ? $timestamp : min($nextChange, $timestamp);
                }
            }
        }

        return $nextChange;
    }

    /**
     * Tags of the pages, their translations in the requested language and all
     * their parents: a change to any of them can change whether a page is
     * visible or how it is shown.
     *
     * @param list<int> $pageIds
     * @return list<string>
     */
    public function findPageCacheTags(array $pageIds, int $languageId = 0): array
    {
        $tags = [];
        foreach ($pageIds as $pageId) {
            $tags['pageId_' . $pageId] = true;
            foreach ($this->findRootline($pageId) as $page) {
                $tags['pageId_' . (int)$page['uid']] = true;
            }
        }
        if ($languageId > 0 && $pageIds !== []) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $translationIds = $queryBuilder
                ->select('uid')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->in('l10n_parent', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY)),
                    $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
                )
                ->executeQuery()
                ->fetchFirstColumn();
            foreach ($translationIds as $translationId) {
                $tags['pageId_' . (int)$translationId] = true;
            }
        }

        return array_keys($tags);
    }

    /**
     * @return list<int> the page and its parents with `extendToSubpages`, empty without a rootline
     */
    private function findRestrictingPages(int $pageId): array
    {
        $rootline = $this->findRootline($pageId);
        if ($rootline === []) {
            return [];
        }
        $restrictingPages = [$pageId];
        foreach ($rootline as $page) {
            if ((int)($page['extendToSubpages'] ?? 0) === 1) {
                $restrictingPages[] = (int)$page['uid'];
            }
        }

        return array_values(array_unique($restrictingPages));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function findRootline(int $pageId): array
    {
        try {
            return GeneralUtility::makeInstance(RootlineUtility::class, $pageId, '', $this->context)->get();
        } catch (RootLineException) {
            return [];
        }
    }

    private function hasVisibleTranslation(int $pageId, int $languageId): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->setRestrictions(new FrontendRestrictionContainer($this->context));

        return $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne() !== false;
    }

    /**
     * @param int|null $pageId the page the record has to be on, null for any
     */
    private function isRecordVisible(string $table, int $uid, ?int $pageId): bool
    {
        $record = $uid > 0 ? $this->findVisible($table, $uid) : null;
        if ($record === null || ($pageId !== null && (int)$record['pid'] !== $pageId)) {
            return false;
        }
        $defaultLanguageUid = (int)($record['l10n_source'] ?? 0);

        return $defaultLanguageUid <= 0 || $this->findVisible($table, $defaultLanguageUid) !== null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findVisible(string $table, int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->setRestrictions(new FrontendRestrictionContainer($this->context));
        $transOrigPointerField = (string)($GLOBALS['TCA'][$table]['ctrl']['transOrigPointerField'] ?? '');
        $queryBuilder->select('uid', 'pid');
        if ($transOrigPointerField !== '') {
            $queryBuilder->addSelect($transOrigPointerField . ' AS l10n_source');
        }
        $record = $queryBuilder
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $record === false ? null : $record;
    }
}
