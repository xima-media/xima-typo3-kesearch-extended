<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion;

use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtectionRegistry;

/**
 * Lets a page indexer include restricted content in the page records of folder 20.
 */
trait RestrictedContentTrait
{
    private function includeRestrictedContent(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_indexerconfig')->insert('tx_kesearch_indexerconfig', [
            'uid' => 1,
            'pid' => 20,
            'title' => 'Pages',
            'type' => 'page',
            'storagepid' => '20',
            'index_content_with_restrictions' => 'yes',
        ]);
    }

    /**
     * As after a full indexing run that rewrote only the given index record.
     */
    private function excludeRestrictedContentAgain(int $rewrittenUid): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_indexerconfig')
            ->update('tx_kesearch_indexerconfig', ['index_content_with_restrictions' => 'no'], ['uid' => 1]);
        $this->get(PageProtectionRegistry::class)->end([20], 1800000000);
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', ['tstamp' => 1800000001], ['uid' => $rewrittenUid]);
    }
}
