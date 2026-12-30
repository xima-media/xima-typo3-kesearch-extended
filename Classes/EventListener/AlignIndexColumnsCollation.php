<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\EventListener;

use TYPO3\CMS\Core\Database\Event\AlterTableDefinitionStatementsEvent;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\WordParts\WordParts;

/**
 * Gives the keywords and the word parts the collation of the existing
 * ke_search columns.
 *
 * A column added to an existing table takes the default collation of the
 * table, which can differ from the columns of ke_search. MySQL then refuses
 * the combined FULLTEXT index, and word parts would fold letters differently
 * than the columns they are built from. A new table gets all columns at once
 * and needs nothing.
 *
 * @internal
 */
final readonly class AlignIndexColumnsCollation
{
    public function __construct(
        private IndexSchema $indexSchema,
    ) {
    }

    public function __invoke(AlterTableDefinitionStatementsEvent $event): void
    {
        $collation = $this->indexSchema->findContentCollation();
        if ($collation === null) {
            return;
        }

        $event->addSqlData(sprintf(
            "CREATE TABLE tx_kesearch_index (\n\t%1\$s text CHARACTER SET %3\$s COLLATE %4\$s,\n\t%2\$s longtext CHARACTER SET %3\$s COLLATE %4\$s\n);",
            RankingField::KEYWORDS,
            WordParts::COLUMN,
            $collation['charset'],
            $collation['collation']
        ));
    }
}
