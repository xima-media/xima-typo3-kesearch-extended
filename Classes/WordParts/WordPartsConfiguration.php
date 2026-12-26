<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\WordParts;

use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;

/**
 * Word parts shape the shared index, so they are switched on in the extension
 * configuration and not per site. They stay off until the database schema has
 * their FULLTEXT index, which the search needs.
 */
class WordPartsConfiguration
{
    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly IndexSchema $indexSchema,
    ) {
    }

    public function isEnabled(): bool
    {
        try {
            $enabled = (bool)$this->extensionConfiguration->get(EmbeddingConfiguration::EXTENSION_KEY, 'wordParts');
        } catch (ExtensionConfigurationExtensionNotConfiguredException|ExtensionConfigurationPathDoesNotExistException) {
            return false;
        }

        return $enabled && $this->indexSchema->hasWordPartsIndex();
    }
}
