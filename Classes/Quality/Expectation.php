<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Quality;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * What a search for a phrase has to return: a record within the first results,
 * or no result for this record at all.
 *
 * @internal
 */
final readonly class Expectation
{
    public const DEFAULT_MAX_POSITION = 10;

    /**
     * @param int $pageId folder the expectation is stored in
     * @param int $languageId -1 for all languages of the site
     * @param string $record table and uid, like "pages_12"
     * @param list<int> $userGroups groups of the visitor, none for an anonymous one
     */
    private function __construct(
        public int $uid,
        public int $pageId,
        public int $languageId,
        public string $phrase,
        public string $record,
        public bool $isAbsent,
        public int $maxPosition,
        public array $userGroups,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int)$row['uid'],
            (int)$row['pid'],
            (int)$row['sys_language_uid'],
            trim((string)$row['phrase']),
            (string)$row['record'],
            (bool)$row['absent'],
            max(1, (int)$row['max_position']),
            GeneralUtility::intExplode(',', (string)$row['user_groups'], true),
        );
    }
}
