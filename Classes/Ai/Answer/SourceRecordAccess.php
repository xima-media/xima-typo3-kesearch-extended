<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;

/**
 * Checks the record of an index row live with the frontend restrictions of the
 * visitor: deleted, hidden, start and end time and user groups. A translation
 * is only shown together with its record in the default language, so both have
 * to pass.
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
        $uid = $type === 'content' ? $this->contentElementUid($row) : (int)($row['orig_uid'] ?? 0);
        if ($uid <= 0 || !isset($GLOBALS['TCA'][$table])) {
            return false;
        }

        $record = $this->findVisible($table, $uid);
        if ($record === null) {
            return false;
        }
        $defaultLanguageUid = (int)($record['l10n_source'] ?? 0);

        return $defaultLanguageUid <= 0 || $this->findVisible($table, $defaultLanguageUid) !== null;
    }

    /**
     * ke_search links a content element as `<page>#c<uid>` and stores no
     * original uid for it.
     *
     * @param array<string, mixed> $row
     */
    private function contentElementUid(array $row): int
    {
        return preg_match('/#c(\d+)$/', (string)($row['targetpid'] ?? ''), $matches) === 1 ? (int)$matches[1] : 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findVisible(string $table, int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->setRestrictions(new FrontendRestrictionContainer($this->context));
        $transOrigPointerField = (string)($GLOBALS['TCA'][$table]['ctrl']['transOrigPointerField'] ?? '');
        $queryBuilder->select('uid');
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
