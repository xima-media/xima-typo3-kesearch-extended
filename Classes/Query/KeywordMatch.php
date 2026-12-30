<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Tpwd\KeSearch\Lib\Db;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Rebuilds the condition of Db::getWhere() for the search words. The match
 * columns are read from the score of ke_search, which starts with them.
 *
 * @internal
 */
final class KeywordMatch
{
    public static function columns(string $scoreExpression): string
    {
        return preg_match('/^MATCH \(([^()]+)\) AGAINST \(/', $scoreExpression, $matches) === 1 ? $matches[1] : '';
    }

    public static function sql(Db $db, string $scoreExpression, ConnectionPool $connectionPool): string
    {
        return sprintf(
            'MATCH (%s) AGAINST (%s IN BOOLEAN MODE)',
            self::columns($scoreExpression),
            $connectionPool->getConnectionForTable(IndexSearch::TABLE)->quote($db->searchContext->getWordsAgainst()),
        );
    }
}
