<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Quality;

use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * @internal
 */
final readonly class ExpectationRepository
{
    public const TABLE = 'tx_ximatypo3kesearchextended_expectation';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @return list<Expectation>
     */
    public function findAll(): array
    {
        $rows = $this->connectionPool->getQueryBuilderForTable(self::TABLE)
            ->select('*')
            ->from(self::TABLE)
            ->orderBy('pid')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(Expectation::fromRow(...), $rows);
    }
}
