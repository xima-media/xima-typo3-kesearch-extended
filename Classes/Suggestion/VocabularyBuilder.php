<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use Tpwd\KeSearch\Service\IndexerConfigurationService;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Rebuilds the vocabulary from the rows of the search index an anonymous
 * visitor may find now.
 *
 * A word keeps the latest end time of its rows, so it disappears once the last
 * of them has expired, even before the next run. Rows that start later are
 * left out until a run after their start.
 *
 * The page indexer adds the text of protected content elements to the public
 * page row when its configuration says so. Such page rows are skipped for the
 * whole storage folder, because the index does not tell which configuration
 * wrote a row.
 */
final readonly class VocabularyBuilder
{
    /** Registry namespace: by storage folder, since when page rows indexed with restricted content are stale. */
    public const REGISTRY_UNPROTECTED_SINCE = 'tx_ximatypo3kesearchextended_unprotected';

    private const INDEX_TABLE = 'tx_kesearch_index';
    private const INDEXER_CONFIGURATION_TABLE = 'tx_kesearch_indexerconfig';
    private const ANONYMOUS_GROUPS = [0, -1];
    private const BATCH_SIZE = 500;
    private const INSERT_BATCH_SIZE = 1000;

    public function __construct(
        private ConnectionPool $connectionPool,
        private Vocabulary $vocabulary,
        private IndexerConfigurationService $indexerConfigurations,
        private Registry $registry,
    ) {
    }

    /**
     * @return array{records: int, words: int}
     */
    public function build(): array
    {
        $minWordLength = $this->vocabulary->getMinWordLength();
        $foldersWithProtectedPageContent = $this->findFoldersWithProtectedPageContent();
        $records = 0;
        /** @var array<int, array<int, array<string, array{records: int, endtime: int}>>> $words */
        $words = [];

        foreach ($this->fetchPublicRows() as $row) {
            $pid = (int)$row['pid'];
            if ($row['type'] === 'page' && (in_array($pid, $foldersWithProtectedPageContent, true)
                || (int)$row['tstamp'] <= (int)$this->registry->get(self::REGISTRY_UNPROTECTED_SINCE, (string)$pid, -1))
            ) {
                continue;
            }
            $records++;
            $language = (int)$row['language'];
            $endtime = (int)$row['endtime'];
            foreach ($this->extractWords($row['title'] . ' ' . $row['content'] . ' ' . $row['hidden_content'], $minWordLength) as $word) {
                $entry = $words[$pid][$language][$word] ?? null;
                $words[$pid][$language][$word] = [
                    'records' => ($entry['records'] ?? 0) + 1,
                    'endtime' => $entry === null ? $endtime : $this->laterEndtime($entry['endtime'], $endtime),
                ];
            }
        }

        // An indexing run of a newly protected configuration may have written rows meanwhile.
        foreach (array_diff($this->findFoldersWithProtectedPageContent(), $foldersWithProtectedPageContent) as $folder) {
            unset($words[$folder]);
        }

        return ['records' => $records, 'words' => $this->replaceVocabulary($words)];
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function fetchPublicRows(): iterable
    {
        $context = new Context();
        $context->setAspect('frontend.user', new UserAspect(null, self::ANONYMOUS_GROUPS));
        $constraints = array_values(GeneralUtility::makeInstance(PageRepository::class, $context)->getDefaultConstraints(self::INDEX_TABLE));
        $lastUid = 0;

        do {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
            $queryBuilder->getRestrictions()->removeAll();
            $rows = $queryBuilder
                ->select('uid', 'pid', 'language', 'type', 'endtime', 'tstamp', 'title', 'content', 'hidden_content')
                ->from(self::INDEX_TABLE)
                ->where(
                    $queryBuilder->expr()->gt('uid', $queryBuilder->createNamedParameter($lastUid, Connection::PARAM_INT)),
                    ...$constraints,
                )
                ->orderBy('uid')
                ->setMaxResults(self::BATCH_SIZE)
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $lastUid = (int)$row['uid'];
                yield $row;
            }
        } while (count($rows) === self::BATCH_SIZE);
    }

    /**
     * Includes hidden and deleted configurations, because the rows they wrote
     * stay in the index until a full indexing run.
     *
     * @return list<int>
     */
    private function findFoldersWithProtectedPageContent(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEXER_CONFIGURATION_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $storageFolders = $queryBuilder
            ->select('storagepid')
            ->from(self::INDEXER_CONFIGURATION_TABLE)
            ->where(
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter('page')),
                $queryBuilder->expr()->eq('index_content_with_restrictions', $queryBuilder->createNamedParameter('yes')),
            )
            ->executeQuery()
            ->fetchFirstColumn();
        // Configurations from files have no record.
        foreach ($this->indexerConfigurations->getConfigurations() as $configuration) {
            if ($configuration['type'] === 'page' && ($configuration['index_content_with_restrictions'] ?? '') === 'yes') {
                $storageFolders[] = $configuration['storagepid'];
            }
        }

        return GeneralUtility::intExplode(',', implode(',', $storageFolders), true);
    }

    /**
     * @return list<string>
     */
    private function extractWords(string $text, int $minWordLength): array
    {
        preg_match_all(Vocabulary::WORD_PATTERN, mb_strtolower($text), $matches);
        $words = array_filter(
            array_unique($matches[0]),
            static fn (string $word): bool => mb_strlen($word) >= $minWordLength && mb_strlen($word) <= Vocabulary::MAX_WORD_LENGTH,
        );

        return array_values($words);
    }

    private function laterEndtime(int $endtime, int $otherEndtime): int
    {
        return $endtime === 0 || $otherEndtime === 0 ? 0 : max($endtime, $otherEndtime);
    }

    /**
     * Replaces all words in one transaction, so searches never see a partly
     * built vocabulary.
     *
     * @param array<int, array<int, array<string, array{records: int, endtime: int}>>> $words
     */
    private function replaceVocabulary(array $words): int
    {
        $connection = $this->connectionPool->getConnectionForTable(Vocabulary::TABLE);

        return $connection->transactional(function (Connection $connection) use ($words): int {
            $connection->createQueryBuilder()->delete(Vocabulary::TABLE)->executeStatement();
            $count = 0;
            $rows = [];
            foreach ($words as $pid => $languages) {
                foreach ($languages as $language => $entries) {
                    foreach ($entries as $word => $entry) {
                        $rows[] = [$pid, $language, (string)$word, $entry['records'], $entry['endtime']];
                        if (count($rows) === self::INSERT_BATCH_SIZE) {
                            $count += $this->insert($connection, $rows);
                            $rows = [];
                        }
                    }
                }
            }

            return $count + $this->insert($connection, $rows);
        });
    }

    /**
     * @param list<array{int, int, string, int, int}> $rows
     */
    private function insert(Connection $connection, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        return $connection->bulkInsert(
            Vocabulary::TABLE,
            $rows,
            ['pid', 'language', 'word', 'records', 'endtime'],
            [Connection::PARAM_INT, Connection::PARAM_INT, Connection::PARAM_STR, Connection::PARAM_INT, Connection::PARAM_INT],
        );
    }
}
