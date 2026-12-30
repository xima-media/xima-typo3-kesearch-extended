<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Statistics;

/**
 * Writes the search statistics of ke_search. The fixtures have the index on page
 * 20 and the search plugin on page 2.
 */
trait SearchStatisticsTrait
{
    /**
     * @param list<int> $daysAgo
     */
    private function searchOnDays(string $phrase, array $daysAgo, int $language = 0, int $startingPoint = 20, ?int $page = 2, int $hits = 0): void
    {
        foreach ($daysAgo as $days) {
            $this->search($phrase, time() - $days * 86400, $language, $startingPoint, $page, $hits);
        }
    }

    /**
     * Writes the rows ke_search writes for a search: the phrase on the first
     * starting point and each word with the page of the plugin.
     */
    private function search(string $phrase, int $tstamp, int $language = 0, int $startingPoint = 20, ?int $page = 2, int $hits = 0): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_search')->insert('tx_kesearch_stat_search', [
            'pid' => $startingPoint,
            'searchphrase' => $phrase,
            'tstamp' => $tstamp,
            'hits' => $hits,
            'language' => $language,
        ]);
        if ($page === null) {
            return;
        }
        foreach (explode(' ', $phrase) as $word) {
            $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_word')->insert('tx_kesearch_stat_word', [
                'pid' => $startingPoint,
                'word' => $word,
                'tstamp' => $tstamp + 1,
                'pageid' => $page,
                'resultsfound' => $hits > 0 ? 1 : 0,
                'language' => $language,
            ]);
        }
    }
}
