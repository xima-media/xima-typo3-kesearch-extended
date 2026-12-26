<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\WordParts;

use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\WordParts\WordParts;

/**
 * Fills the word parts of imported index rows like the indexer does, so a
 * search can be compared with and without them on the same rows.
 */
trait WordPartsTrait
{
    private function switchWordParts(bool $enabled): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['xima_typo3_kesearch_extended']['wordParts'] = $enabled ? '1' : '0';
    }

    private function fillWordParts(bool $withKeywords): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tx_kesearch_index');
        foreach ($connection->select(['*'], 'tx_kesearch_index')->fetchAllAssociative() as $row) {
            $texts = [(string)$row['title'], (string)$row['content'], (string)$row['hidden_content']];
            if ($withKeywords) {
                $texts[] = (string)$row[RankingField::KEYWORDS];
            }
            $connection->update('tx_kesearch_index', [WordParts::COLUMN => WordParts::build(...$texts)], ['uid' => $row['uid']]);
        }
    }
}
