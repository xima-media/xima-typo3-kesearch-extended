<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;

/**
 * The ranking factors the configuration files set on pages, as of the last
 * successful import. They are never written to the pages. An indexing run reads
 * them when it starts, so an import during the run cannot give siblings different factors.
 *
 * @internal
 */
class FilePageRankings
{
    /**
     * @var array<int, string>|null
     */
    private ?array $factors = null;

    public function __construct(
        private readonly ManagedRecordRepository $repository,
    ) {
    }

    /**
     * @return array<int, string> factors by page uid, only for pages a file sets
     */
    public function findAll(): array
    {
        return $this->factors ?? $this->read();
    }

    /**
     * @return array<int, string> the factors as of now, which findAll() returns from then on
     */
    public function read(): array
    {
        $factors = [];
        foreach ($this->repository->findPageRankings() as $row) {
            $factors[(int)$row['record_uid']] = (string)json_decode((string)$row['payload'], true, flags: JSON_THROW_ON_ERROR)['factor'];
        }

        return $this->factors = $factors;
    }
}
