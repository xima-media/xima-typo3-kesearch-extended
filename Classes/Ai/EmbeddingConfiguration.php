<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Model and dimensions shape the shared index, so they live in the extension
 * configuration and not in site settings.
 *
 * @internal
 */
final readonly class EmbeddingConfiguration
{
    public const EXTENSION_KEY = 'xima_typo3_kesearch_extended';

    private const DEFAULT_MODEL = 'embeddinggemma';
    private const DEFAULT_DIMENSIONS = 768;

    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
    ) {
    }

    public function model(): string
    {
        $model = trim((string)$this->read('embeddingModel'));

        return $model !== '' ? $model : self::DEFAULT_MODEL;
    }

    public function dimensions(): int
    {
        $dimensions = (int)$this->read('embeddingDimensions');

        return $dimensions > 0 ? $dimensions : self::DEFAULT_DIMENSIONS;
    }

    /**
     * Empty lets AiM pick a provider, which may switch to another model.
     */
    public function provider(): string
    {
        return trim((string)$this->read('aimProvider'));
    }

    /**
     * Distances depend on the model, so a cutoff only makes sense for the model of the index.
     */
    public function semanticMaxDistance(): float
    {
        $distance = $this->read('semanticMaxDistance');

        return is_numeric($distance) ? max(0.0, (float)$distance) : 0.0;
    }

    private function read(string $path): mixed
    {
        try {
            return $this->extensionConfiguration->get(self::EXTENSION_KEY, $path);
        } catch (ExtensionConfigurationExtensionNotConfiguredException|ExtensionConfigurationPathDoesNotExistException) {
            return null;
        }
    }
}
