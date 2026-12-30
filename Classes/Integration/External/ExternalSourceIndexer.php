<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Stores the documents of an external source in the index during a full run
 * of ke_search, which then removes the rows of documents that disappeared.
 *
 * A run that is not complete keeps the rows of the source instead: an invalid
 * configuration, an unavailable source, an unexpected error of the adapter, no
 * stored document, more than 10 % failed documents or fewer than min_ratio
 * times the rows before. It refreshes their timestamp, so the cleanup of
 * ke_search keeps them, and reports an error. Once the last complete run is
 * more than max_stale_days ago, the timestamp is set to 0 instead and the
 * cleanup removes the rows, so content withdrawn from a failing source does
 * not stay searchable.
 *
 * @internal
 */
final readonly class ExternalSourceIndexer
{
    private const INDEX_TABLE = 'tx_kesearch_index';

    private const REGISTRY_NAMESPACE = 'tx_ximatypo3kesearchextended';

    private const SECONDS_PER_DAY = 86400;

    private const ALL_LANGUAGES = -1;

    private const MAX_FAILED_PERCENT = 10;

    /**
     * @param iterable<ExternalSourceAdapterInterface> $adapters
     */
    public function __construct(
        private iterable $adapters,
        private ConnectionPool $connectionPool,
        private Registry $registry,
        private SiteFinder $siteFinder,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<array-key, mixed> $indexerConfiguration
     */
    public function index(array $indexerConfiguration, IndexerRunner $indexerRunner): ExternalSourceReport
    {
        $recordType = SourceConfiguration::recordTypeOf($indexerConfiguration);
        if ($recordType === null) {
            return $this->failed('The configuration has no valid identifier, so it has no rows to keep.');
        }
        $rowsBefore = $this->countRows($recordType);
        try {
            $configuration = SourceConfiguration::fromIndexerConfiguration($indexerConfiguration);
            $adapter = $this->adapterFor($configuration);
            $languageOf = $this->languageResolver($configuration);
            [$stored, $skipped, $failed, $kept] = $this->store($adapter->fetch($configuration), $configuration, $languageOf, $indexerRunner);
            if ($stored === 0) {
                throw new SourceUnavailableException('No document was stored.', 1798300101);
            }
            if ($failed * 100 > ($stored + $skipped + $failed) * self::MAX_FAILED_PERCENT) {
                throw new SourceUnavailableException(sprintf('%d of %d documents failed.', $failed, $stored + $skipped + $failed), 1798300106);
            }
            if ($stored + $kept < $configuration->minRatio * $rowsBefore) {
                throw new SourceUnavailableException(sprintf('Only %d documents were stored, the index had %d.', $stored + $kept, $rowsBefore), 1798300102);
            }
        } catch (InvalidSourceConfigurationException|SourceUnavailableException $exception) {
            return $this->keepRows($indexerConfiguration, $recordType, $exception->getMessage());
        } catch (\Throwable $exception) {
            return $this->keepRows($indexerConfiguration, $recordType, 'Unexpected error ' . $exception::class . ' (' . $exception->getCode() . '): ' . $exception->getMessage());
        }

        $this->registry->set(self::REGISTRY_NAMESPACE, $this->lastCompleteRunKey($recordType), time());

        return new ExternalSourceReport(
            sprintf('Stored: %d, skipped: %d.', $stored, $skipped) . ($failed > 0 ? sprintf(' Failed: %d, of which kept from the last run: %d.', $failed, $kept) : ''),
            [],
        );
    }

    /**
     * @param iterable<ExternalDocument|FailedDocument> $documents
     * @param \Closure(?string): ?int $languageOf
     * @return array{int, int, int, int} the numbers of stored, skipped and failed documents, and of failed documents with a row
     */
    private function store(iterable $documents, SourceConfiguration $configuration, \Closure $languageOf, IndexerRunner $indexerRunner): array
    {
        $stored = 0;
        $skipped = 0;
        $failed = 0;
        $kept = 0;
        $originalUids = [];
        foreach ($documents as $document) {
            $originalUid = $this->originalUid($document->id);
            $problem = match (true) {
                trim($document->id) === '' => 'it has no id',
                isset($originalUids[$originalUid]) => 'its id is not unique',
                default => null,
            };
            if ($problem !== null) {
                $skipped++;
                $this->logSkipped($document, $configuration, $problem);
                continue;
            }
            if ($document instanceof FailedDocument) {
                $originalUids[$originalUid] = true;
                $failed++;
                $hasRow = $this->refreshRow($configuration, $originalUid);
                $kept += (int)$hasRow;
                $this->logger->warning('Document "{id}" of external source "{source}" failed, {row}: {reason}', ['id' => $document->id, 'source' => $configuration->identifier, 'row' => $hasRow ? 'its row is kept' : 'it has no row yet', 'reason' => $document->reason]);
                continue;
            }
            $language = $languageOf($document->locale);
            $problem = match (true) {
                !$this->isWebUrl($document->url) => 'its URL is no http or https URL',
                trim($document->title) === '' => 'it has no title',
                $language === null => 'no language of the site matches its locale',
                default => null,
            };
            if ($problem !== null) {
                $skipped++;
                $this->logSkipped($document, $configuration, $problem);
                continue;
            }
            $originalUids[$originalUid] = true;
            $isStored = $indexerRunner->storeInIndex(
                $configuration->storagePid,
                $document->title,
                $configuration->getRecordType(),
                $document->url,
                $document->content,
                '',
                '',
                $document->abstract,
                $language,
                $document->starttime,
                $document->endtime,
                '',
                false,
                ['orig_uid' => $originalUid, 'sortdate' => $document->sortdate],
            );
            if (!$isStored) {
                throw new SourceUnavailableException(sprintf('ke_search did not store document "%s".', $document->id), 1798300105);
            }
            $stored++;
        }

        return [$stored, $skipped, $failed, $kept];
    }

    private function logSkipped(ExternalDocument|FailedDocument $document, SourceConfiguration $configuration, string $problem): void
    {
        $this->logger->warning('Skipped document "{id}" of external source "{source}": {problem}.', ['id' => $document->id, 'source' => $configuration->identifier, 'problem' => $problem]);
    }

    /**
     * Counts first, because MySQL reports no affected row for a timestamp
     * that is already current.
     *
     * @return bool whether the document has a row
     */
    private function refreshRow(SourceConfiguration $configuration, int $originalUid): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = (int)$queryBuilder
            ->count('uid')
            ->from(self::INDEX_TABLE)
            ->where(...$this->rowOf($queryBuilder, $configuration, $originalUid))
            ->executeQuery()
            ->fetchOne();
        if ($rows === 0) {
            return false;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder
            ->update(self::INDEX_TABLE)
            ->set('tstamp', time())
            ->where(...$this->rowOf($queryBuilder, $configuration, $originalUid))
            ->executeStatement();

        return true;
    }

    /**
     * @return list<string>
     */
    private function rowOf(QueryBuilder $queryBuilder, SourceConfiguration $configuration, int $originalUid): array
    {
        return [
            $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter($configuration->getRecordType())),
            $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($configuration->storagePid, Connection::PARAM_INT)),
            $queryBuilder->expr()->eq('orig_uid', $queryBuilder->createNamedParameter((string)$originalUid)),
        ];
    }

    /**
     * @param array<array-key, mixed> $indexerConfiguration
     */
    private function keepRows(array $indexerConfiguration, string $recordType, string $reason): ExternalSourceReport
    {
        $now = time();
        $lastCompleteRunKey = $this->lastCompleteRunKey($recordType);
        $lastCompleteRun = $this->registry->get(self::REGISTRY_NAMESPACE, $lastCompleteRunKey);
        if (!is_int($lastCompleteRun)) {
            $lastCompleteRun = $now;
            $this->registry->set(self::REGISTRY_NAMESPACE, $lastCompleteRunKey, $lastCompleteRun);
        }
        $maxStaleDays = SourceConfiguration::maxStaleDaysOf($indexerConfiguration);
        $isStale = $now - $lastCompleteRun >= $maxStaleDays * self::SECONDS_PER_DAY;

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder
            ->update(self::INDEX_TABLE)
            ->set('tstamp', $isStale ? 0 : $now)
            ->where($queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter($recordType)))
            ->executeStatement();
        $rows = $this->countRows($recordType);

        $error = $isStale
            ? sprintf('%s The %d rows of the source are removed, its last complete run is more than %d days ago.', $reason, $rows, $maxStaleDays)
            : sprintf('%s The %d rows of the source are kept.', $reason, $rows);

        return $this->failed($error);
    }

    private function failed(string $error): ExternalSourceReport
    {
        $this->logger->error($error);

        return new ExternalSourceReport('Not indexed: ' . $error, [$error]);
    }

    private function countRows(string $recordType): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::INDEX_TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return (int)$queryBuilder
            ->count('uid')
            ->from(self::INDEX_TABLE)
            ->where($queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter($recordType, Connection::PARAM_STR)))
            ->executeQuery()
            ->fetchOne();
    }

    private function adapterFor(SourceConfiguration $configuration): ExternalSourceAdapterInterface
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter::getIdentifier() === $configuration->adapter) {
                return $adapter;
            }
        }

        throw new InvalidSourceConfigurationException(sprintf('Unknown adapter "%s".', $configuration->adapter), 1798300103);
    }

    /**
     * A document without locale is stored for all languages. A fixed language
     * applies to every other document. Otherwise a locale matches the language
     * of the site of the storage page with the same locale, else the first with
     * the same language code.
     *
     * @return \Closure(?string): ?int
     */
    private function languageResolver(SourceConfiguration $configuration): \Closure
    {
        if ($configuration->languageId !== null) {
            $languageId = $configuration->languageId;
            return static fn (?string $locale): int => $locale === null ? self::ALL_LANGUAGES : $languageId;
        }
        try {
            $languages = $this->siteFinder->getSiteByPageId($configuration->storagePid)->getLanguages();
        } catch (SiteNotFoundException $exception) {
            throw new InvalidSourceConfigurationException('Option "language: auto" needs a storage page inside a site.', 1798300104, $exception);
        }

        return static function (?string $locale) use ($languages): ?int {
            if ($locale === null) {
                return self::ALL_LANGUAGES;
            }
            $locale = new Locale($locale);
            foreach ($languages as $language) {
                if ($language->getLocale()->getName() === $locale->getName()) {
                    return $language->getLanguageId();
                }
            }
            foreach ($languages as $language) {
                if ($language->getLocale()->getLanguageCode() === $locale->getLanguageCode()) {
                    return $language->getLanguageId();
                }
            }

            return null;
        };
    }

    /**
     * ke_search compares the original uid as integer, so the id is mapped to
     * 52 bits, which MySQL compares exactly against the string column.
     */
    private function originalUid(string $id): int
    {
        return (int)hexdec(substr(sha1($id), 0, 13));
    }

    private function isWebUrl(string $url): bool
    {
        return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) && (string)parse_url($url, PHP_URL_HOST) !== '';
    }

    private function lastCompleteRunKey(string $recordType): string
    {
        return 'lastCompleteRun.' . $recordType;
    }
}
