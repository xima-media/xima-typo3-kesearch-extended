<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Hybrid;

/**
 * Keyword scores and vector similarities have no common scale, so only the position
 * of a record in each list counts: every list adds 1 / (k + position) to its score.
 *
 * @internal
 */
final class ReciprocalRankFusion
{
    private const K = 60;

    /**
     * @param list<int> ...$rankings record uids, best first
     * @return list<int> the uids of all lists, best first; ties keep the order of the earlier list
     */
    public static function fuse(array ...$rankings): array
    {
        $scores = [];
        foreach ($rankings as $ranking) {
            foreach ($ranking as $index => $uid) {
                $scores[$uid] = ($scores[$uid] ?? 0.0) + 1 / (self::K + $index + 1);
            }
        }
        arsort($scores);

        return array_keys($scores);
    }
}
