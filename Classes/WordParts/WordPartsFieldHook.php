<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\WordParts;

/**
 * ke_search only stores the columns it knows and the registered ones.
 */
final class WordPartsFieldHook
{
    /**
     * @param list<string> $additionalFields
     */
    public function registerAdditionalFields(array &$additionalFields): void
    {
        $additionalFields[] = WordParts::COLUMN;
    }
}
