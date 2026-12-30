<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Pinned;

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Records that can be pinned, with the way ke_search stores them in its index.
 *
 * @internal
 */
enum PinnedRecordType: string
{
    case Page = 'pages';
    case Content = 'tt_content';
    case News = 'tx_news_domain_model_news';
    case Address = 'tt_address';

    /**
     * @return non-empty-list<string> tables an editor can choose from
     */
    public static function availableTables(): array
    {
        $tables = [self::Page->value, self::Content->value];
        if (ExtensionManagementUtility::isLoaded('news')) {
            $tables[] = self::News->value;
        }
        if (ExtensionManagementUtility::isLoaded('tt_address')) {
            $tables[] = self::Address->value;
        }

        return $tables;
    }

    /**
     * @return non-empty-list<string> types of the index rows of these records
     */
    public function indexTypes(): array
    {
        return match ($this) {
            self::Page => ['page'],
            self::Content => ['content'],
            self::News => ['news', 'external:news'],
            self::Address => ['tt_address'],
        };
    }

    /**
     * SQL for the uid of the record an index row belongs to. A page keeps its
     * default language uid in every language. A content element has no original
     * uid, only the link "<page>#c<uid>".
     */
    public function uidExpression(): string
    {
        return match ($this) {
            self::Page => 'targetpid',
            self::Content => 'SUBSTRING_INDEX(targetpid, \'#c\', -1)',
            self::News, self::Address => 'orig_uid',
        };
    }
}
