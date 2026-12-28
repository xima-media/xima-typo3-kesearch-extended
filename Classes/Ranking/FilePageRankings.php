<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;

/**
 * The ranking factors the configuration files set on pages, as of the last
 * successful import. They are never written to the pages.
 */
class FilePageRankings
{
    public function __construct(
        private readonly ManagedRecordRepository $repository,
    ) {
    }

    /**
     * @param list<int> $pageIds
     * @return array<int, string> factors by page uid, only for pages a file sets
     */
    public function findByPageIds(array $pageIds): array
    {
        $factors = [];
        foreach ($this->repository->findPageRankings($pageIds) as $row) {
            $factors[(int)$row['record_uid']] = (string)json_decode((string)$row['payload'], true, flags: JSON_THROW_ON_ERROR)['factor'];
        }

        return $factors;
    }
}
