<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\WordParts;

use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;

/**
 * ke_search only stores the columns it knows and the registered ones. The
 * column is registered once the database schema has it, so indexing keeps
 * working until the schema is updated.
 *
 * @internal
 */
final readonly class WordPartsFieldHook
{
    public function __construct(
        private IndexSchema $indexSchema,
    ) {
    }

    /**
     * @param list<string> $additionalFields
     */
    public function registerAdditionalFields(array &$additionalFields): void
    {
        if ($this->indexSchema->hasWordPartsIndex()) {
            $additionalFields[] = WordParts::COLUMN;
        }
    }
}
