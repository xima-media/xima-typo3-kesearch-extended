<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use Tpwd\KeSearch\Lib\Db;

/**
 * Stands for any other extension that joins a table to the search query.
 */
final class JoinTableHook
{
    /**
     * @param array<string, mixed> $queryParts
     * @return array<string, mixed>
     */
    public function getQueryParts(array $queryParts, Db $db, string $searchwordQuoted): array
    {
        $queryParts['JOIN'] = ['be_users' => 'be_users.uid = 1'];

        return $queryParts;
    }
}
