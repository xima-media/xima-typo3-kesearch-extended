<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * The options of an indexer configuration of the type below, from a ke_search
 * YAML file, which passes scalar options through. Options of an adapter stay
 * in $options and are checked by the adapter.
 */
final readonly class SourceConfiguration
{
    public const INDEXER_TYPE = 'kesearch_extended_external';

    private const RECORD_TYPE_PREFIX = 'external_';

    private const DEFAULT_MIN_RATIO = 0.5;

    private const DEFAULT_MAX_STALE_DAYS = 7;

    /**
     * @param ?int $languageId the language of all documents, null to match their locale against the site of the storage page
     * @param array<array-key, mixed> $options all options of the indexer configuration
     */
    private function __construct(
        public string $identifier,
        public int $storagePid,
        public string $adapter,
        public string $sourceUrl,
        public ?int $languageId,
        public float $minRatio,
        public int $maxStaleDays,
        public array $options,
    ) {
    }

    /**
     * @internal
     *
     * @param array<array-key, mixed> $indexerConfiguration
     */
    public static function isExternalSource(array $indexerConfiguration): bool
    {
        return ($indexerConfiguration['type'] ?? null) === self::INDEXER_TYPE;
    }

    /**
     * @param array<array-key, mixed> $indexerConfiguration
     * @throws InvalidSourceConfigurationException
     */
    public static function fromIndexerConfiguration(array $indexerConfiguration): self
    {
        $storagePid = $indexerConfiguration['storagepid'] ?? '';
        if (!MathUtility::canBeInterpretedAsInteger($storagePid) || (int)$storagePid <= 0) {
            throw new InvalidSourceConfigurationException('Option "storagepid" needs the uid of one page.', 1798300001);
        }
        $adapter = trim((string)($indexerConfiguration['adapter'] ?? ''));
        if ($adapter === '') {
            throw new InvalidSourceConfigurationException('Option "adapter" is missing.', 1798300002);
        }
        $sourceUrl = trim((string)($indexerConfiguration['source_url'] ?? ''));
        if (!GeneralUtility::isValidUrl($sourceUrl) || !in_array(parse_url($sourceUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new InvalidSourceConfigurationException('Option "source_url" needs an http or https URL.', 1798300003);
        }
        $minRatio = $indexerConfiguration['min_ratio'] ?? self::DEFAULT_MIN_RATIO;
        if (!is_numeric($minRatio) || (float)$minRatio < 0 || (float)$minRatio > 1) {
            throw new InvalidSourceConfigurationException('Option "min_ratio" needs a number from 0 to 1.', 1798300004);
        }

        return new self(
            self::identifierOf($indexerConfiguration),
            (int)$storagePid,
            $adapter,
            $sourceUrl,
            self::languageIdOf($indexerConfiguration),
            (float)$minRatio,
            self::parseMaxStaleDays($indexerConfiguration),
            $indexerConfiguration,
        );
    }

    /**
     * The type of the index records of this source, null if the identifier
     * cannot name one.
     *
     * @internal
     *
     * @param array<array-key, mixed> $indexerConfiguration
     */
    public static function recordTypeOf(array $indexerConfiguration): ?string
    {
        try {
            return self::RECORD_TYPE_PREFIX . self::identifierOf($indexerConfiguration);
        } catch (InvalidSourceConfigurationException) {
            return null;
        }
    }

    /**
     * Also for a configuration with other errors, whose rows are kept.
     *
     * @internal
     *
     * @param array<array-key, mixed> $indexerConfiguration
     */
    public static function maxStaleDaysOf(array $indexerConfiguration): int
    {
        try {
            return self::parseMaxStaleDays($indexerConfiguration);
        } catch (InvalidSourceConfigurationException) {
            return self::DEFAULT_MAX_STALE_DAYS;
        }
    }

    public function getRecordType(): string
    {
        return self::RECORD_TYPE_PREFIX . $this->identifier;
    }

    /**
     * @param array<array-key, mixed> $indexerConfiguration
     */
    private static function identifierOf(array $indexerConfiguration): string
    {
        $identifier = (string)($indexerConfiguration['identifier'] ?? '');
        if (preg_match('/^[A-Za-z0-9_.-]{1,100}\z/', $identifier) !== 1) {
            throw new InvalidSourceConfigurationException('Option "identifier" may only contain letters, digits, "_", "-" and ".".', 1798300005);
        }

        return $identifier;
    }

    /**
     * @param array<array-key, mixed> $indexerConfiguration
     */
    private static function languageIdOf(array $indexerConfiguration): ?int
    {
        $language = $indexerConfiguration['language'] ?? 'auto';
        if ($language === 'auto') {
            return null;
        }
        if (!MathUtility::canBeInterpretedAsInteger($language) || (int)$language < -1) {
            throw new InvalidSourceConfigurationException('Option "language" needs "auto" or a language id.', 1798300006);
        }

        return (int)$language;
    }

    /**
     * @param array<array-key, mixed> $indexerConfiguration
     */
    private static function parseMaxStaleDays(array $indexerConfiguration): int
    {
        $maxStaleDays = $indexerConfiguration['max_stale_days'] ?? self::DEFAULT_MAX_STALE_DAYS;
        if (!MathUtility::canBeInterpretedAsInteger($maxStaleDays) || (int)$maxStaleDays < 0) {
            throw new InvalidSourceConfigurationException('Option "max_stale_days" needs a number of days from 0.', 1798300007);
        }

        return (int)$maxStaleDays;
    }
}
