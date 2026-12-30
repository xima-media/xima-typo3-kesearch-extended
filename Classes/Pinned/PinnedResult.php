<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;

/**
 * Records that come first in a search for one of the phrases.
 *
 * @internal
 */
final readonly class PinnedResult
{
    /**
     * @param non-empty-list<string> $phrases
     * @param non-empty-list<string> $records table and uid, like "pages_12"
     */
    private function __construct(
        public array $phrases,
        public array $records,
    ) {
    }

    /**
     * @param string $phrases one phrase per line
     * @param string $records comma-separated tables and uids
     */
    public static function fromRecord(string $phrases, string $records): ?self
    {
        $phrases = SynonymGroup::readLines($phrases);
        $records = array_values(array_unique(array_filter(explode(',', $records))));

        return $phrases === [] || $records === [] ? null : new self($phrases, $records);
    }
}
