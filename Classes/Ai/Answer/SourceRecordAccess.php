<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;

/**
 * Checks the record of an index row live with the frontend restrictions of the
 * visitor: deleted, hidden, start and end time and user groups. A connected
 * translation is only shown together with its record in the default language,
 * so both have to pass.
 */
final readonly class SourceRecordAccess
{
    /**
     * Index record types of ke_search and the table of their records.
     */
    private const TABLES = [
        'content' => 'tt_content',
        'news' => 'tx_news_domain_model_news',
    ];

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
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
        if (!isset($GLOBALS['TCA'][$table])) {
            return false;
        }

        if ($type === 'content') {
            [$pageId, $uid] = $this->contentElementOf($row);
        } else {
            $pageId = null;
            $uid = (int)($row['orig_uid'] ?? 0);
        }
        $record = $uid > 0 ? $this->findVisible($table, $uid) : null;
        if ($record === null || ($pageId !== null && (int)$record['pid'] !== $pageId)) {
            return false;
        }
        $defaultLanguageUid = (int)($record['l10n_source'] ?? 0);

        return $defaultLanguageUid <= 0 || $this->findVisible($table, $defaultLanguageUid) !== null;
    }

    /**
     * ke_search links a content element as `<page>#c<uid>` and stores no
     * original uid for it. The link is only checked for its page while the
     * element is still on that page.
     *
     * @param array<string, mixed> $row
     * @return array{int, int} page and uid
     */
    private function contentElementOf(array $row): array
    {
        if (preg_match('/^(\d+)#c(\d+)$/', (string)($row['targetpid'] ?? ''), $matches) !== 1) {
            return [0, 0];
        }

        return [(int)$matches[1], (int)$matches[2]];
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
