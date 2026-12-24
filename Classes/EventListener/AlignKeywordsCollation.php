<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\EventListener;

use TYPO3\CMS\Core\Database\Event\AlterTableDefinitionStatementsEvent;
use Xima\XimaTypo3KesearchExtended\Ranking\KeywordsSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Gives the keywords the collation of the existing ke_search columns.
 *
 * A column added to an existing table takes the default collation of the
 * table, which can differ from the columns of ke_search. MySQL then refuses
 * the combined FULLTEXT index. A new table gets all columns at once and needs
 * nothing.
 */
final readonly class AlignKeywordsCollation
{
    public function __construct(
        private KeywordsSchema $keywordsSchema,
    ) {
    }

    public function __invoke(AlterTableDefinitionStatementsEvent $event): void
    {
        $collation = $this->keywordsSchema->findContentCollation();
        if ($collation === null) {
            return;
        }

        $event->addSqlData(sprintf(
            "CREATE TABLE tx_kesearch_index (\n\t%s text CHARACTER SET %s COLLATE %s\n);",
            RankingField::KEYWORDS,
            $collation['charset'],
            $collation['collation']
        ));
    }
}
