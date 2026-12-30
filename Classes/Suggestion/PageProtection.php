<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use Tpwd\KeSearch\Service\IndexerConfigurationService;

/**
 * Tells which storage folders may hold page rows with restricted content.
 *
 * Hidden and deleted configurations count too, because the rows they wrote stay
 * in the index until a full indexing run. Once the protection of the folder
 * ended, only marked edits and indexing runs can leave such rows behind.
 *
 * @internal
 */
final readonly class PageProtection
{
    public function __construct(
        private PageProtectionRegistry $registry,
        private IndexerConfigurationService $indexerConfigurations,
    ) {
    }

    /**
     * @return array{folders: list<int>, unprotectedSince: array<int, int>} folders to leave out, and since when the rows of others are stale
     */
    public function read(): array
    {
        $protection = $this->readFolders();
        $folders = array_keys($protection['inUse'] + $protection['left']);
        sort($folders);

        return ['folders' => $folders, 'unprotectedSince' => $protection['ended']];
    }

    /**
     * Literal SQL on tx_kesearch_index, for queries with and without parameters.
     *
     * @param array{folders: list<int>, unprotectedSince: array<int, int>} $protection as read() returns it
     * @return string leaves out the page rows that may hold restricted content
     */
    public static function condition(array $protection): string
    {
        $restricted = [];
        if ($protection['folders'] !== []) {
            $restricted[] = 'pid IN (' . implode(',', $protection['folders']) . ')';
        }
        foreach ($protection['unprotectedSince'] as $folder => $time) {
            $restricted[] = sprintf('(pid = %d AND tstamp <= %d)', $folder, $time);
        }

        return $restricted === [] ? '1 = 1' : "NOT (type = 'page' AND (" . implode(' OR ', $restricted) . '))';
    }

    /**
     * @return list<int> folders that no configuration in use or being saved protects any more, but whose protection did not end yet
     */
    public function findFoldersToEnd(): array
    {
        $protection = $this->readFolders();

        return array_keys(array_diff_key($protection['left'], $protection['inUse'], $protection['beingSaved']));
    }

    /**
     * An edit is marked before it is written, and a mark is removed together
     * with the end of the protection. Reading in the same order misses neither.
     *
     * @return array{inUse: array<int, int>, left: array<int, mixed>, beingSaved: array<int, mixed>, ended: array<int, int>} by storage folder
     */
    private function readFolders(): array
    {
        $inUse = [];
        $unused = [];
        foreach ($this->registry->findRecords() as $record) {
            $folders = array_flip(PageProtectionRegistry::protectedFolders($record));
            if ($record['hidden'] || $record['deleted']) {
                $unused += $folders;
            } else {
                $inUse += $folders;
            }
        }
        // Configurations from files have no record.
        foreach ($this->indexerConfigurations->getConfigurations() as $configuration) {
            $inUse += array_flip(PageProtectionRegistry::protectedFolders($configuration));
        }
        $edited = $this->registry->findEdited();
        $ended = $this->registry->findEnded();

        return [
            'inUse' => $inUse,
            'left' => $edited + array_diff_key($unused, $ended),
            'beingSaved' => array_filter($edited, PageProtectionRegistry::isBeingSaved(...)),
            'ended' => $ended,
        ];
    }
}
