<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use Tpwd\KeSearch\Lib\Db;

/**
 * Stands for any other extension that adds a column to the search query.
 */
final class AppendColumnHook
{
    /**
     * @param array<string, mixed> $queryParts
     * @return array<string, mixed>
     */
    public function getQueryParts(array $queryParts, Db $db, string $searchwordQuoted): array
    {
        $queryParts['SELECT'] .= ', tx_kesearch_index.uid AS appended_column';

        return $queryParts;
    }
}
