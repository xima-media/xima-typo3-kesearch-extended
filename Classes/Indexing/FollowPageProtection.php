<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Indexing;

use Tpwd\KeSearch\Event\ModifyFieldValuesBeforeStoringEvent;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtection;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtectionRegistry;

/**
 * Marks the storage folders an indexing run writes restricted content to, and
 * ends the protection of those that no longer need it.
 *
 * The run keeps the configurations it started with, so what it writes tells
 * more than the records, which an editor may change meanwhile.
 */
final class FollowPageProtection
{
    /** @var list<int> */
    private array $protectedFolders = [];

    public function __construct(
        private readonly PageProtection $pageProtection,
        private readonly PageProtectionRegistry $registry,
    ) {
    }

    /**
     * ke_search calls this at the start of every run, before it writes rows.
     *
     * Stale rows can be as new as this second. Waiting for the next one tells
     * them from the rows of this run.
     */
    public function registerAdditionalFields(): void
    {
        $this->protectedFolders = [];
        $protection = $this->pageProtection->read();
        if ($protection['folders'] !== [] || max([0, ...$protection['unprotectedSince']]) >= time()) {
            time_sleep_until(time() + 1);
        }
    }

    public function __invoke(ModifyFieldValuesBeforeStoringEvent $event): void
    {
        $configuration = $event->getIndexerConfig();
        $newFolders = array_diff(PageProtectionRegistry::protectedFolders($configuration), $this->protectedFolders);
        if ($newFolders !== []) {
            $this->registry->markFolders($configuration);
            array_push($this->protectedFolders, ...$newFolders);
        }
    }

    /**
     * ke_search calls this at the end of a full run, right before it deletes
     * the rows the run did not write.
     */
    public function cleanup(string $where, IndexerRunner $indexerRunner): string
    {
        $folders = array_diff($this->pageProtection->findFoldersToEnd(), $this->protectedFolders);
        $this->registry->end(array_values($folders), $indexerRunner->startTime);

        return '';
    }
}
