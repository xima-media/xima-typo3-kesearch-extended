<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Indexing;

use Tpwd\KeSearch\Event\ModifyFieldValuesBeforeStoringEvent;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Stores the keywords of indexed pages and news on their index row. Each
 * language stores the keywords of its own record.
 *
 * @internal
 */
final readonly class StoreKeywords
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    public function __invoke(ModifyFieldValuesBeforeStoringEvent $event): void
    {
        $fieldValues = $event->getFieldValues();
        $fieldValues[RankingField::KEYWORDS] = $this->findKeywords((string)($event->getIndexerConfig()['type'] ?? ''), $fieldValues);
        $event->setFieldValues($fieldValues);
    }

    /**
     * @param array<string, mixed> $fieldValues
     */
    private function findKeywords(string $indexerType, array $fieldValues): string
    {
        $rowType = (string)($fieldValues['type'] ?? '');
        if ($indexerType === 'page' && $rowType === 'page') {
            return $this->findPageKeywords((int)($fieldValues['targetpid'] ?? 0), (int)($fieldValues['language'] ?? 0));
        }
        if ($indexerType === 'news' && in_array($rowType, ['news', 'external:news'], true)) {
            return $this->findKeywordsOf('tx_news_domain_model_news', ['uid' => (int)($fieldValues['orig_uid'] ?? 0)]);
        }

        return '';
    }

    private function findPageKeywords(int $defaultLanguagePageUid, int $language): string
    {
        if ($language > 0) {
            return $this->findKeywordsOf('pages', ['l10n_parent' => $defaultLanguagePageUid, 'sys_language_uid' => $language]);
        }

        return $this->findKeywordsOf('pages', ['uid' => $defaultLanguagePageUid]);
    }

    /**
     * @param array<string, int> $identifiers
     */
    private function findKeywordsOf(string $table, array $identifiers): string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction(0));
        $queryBuilder->select('keywords')->from($table)->setMaxResults(1);
        foreach ($identifiers as $column => $value) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($column, $queryBuilder->createNamedParameter($value)));
        }

        return trim((string)$queryBuilder->executeQuery()->fetchOne());
    }
}
