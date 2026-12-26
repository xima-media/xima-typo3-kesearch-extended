<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Fetches the documents of one kind of external source. An adapter never
 * writes to the index: storing, removing and keeping rows on errors is done
 * once for all adapters by ExternalSourceIndexer.
 */
#[AutoconfigureTag(self::TAG)]
interface ExternalSourceAdapterInterface
{
    public const TAG = 'kesearch_extended.external_source_adapter';

    /**
     * The value of the option `adapter` of the indexer configuration.
     */
    public static function getIdentifier(): string;

    /**
     * Yields only documents an anonymous visitor of the source may see, or
     * throws while doing so. A document that fails only this time, like a
     * page after a timeout, is yielded as FailedDocument to keep its row.
     *
     * @return iterable<ExternalDocument|FailedDocument>
     * @throws InvalidSourceConfigurationException if an option of the adapter is missing or invalid
     * @throws SourceUnavailableException if the documents would be incomplete
     */
    public function fetch(SourceConfiguration $configuration): iterable;
}
