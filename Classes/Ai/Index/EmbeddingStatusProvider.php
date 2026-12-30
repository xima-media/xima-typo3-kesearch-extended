<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Index;

use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;

/**
 * Embeddings are optional, so a missing package or database is information, not a
 * problem. Once both are there, everything that keeps embeddings from being complete
 * is a warning or an error.
 *
 * @internal
 */
final readonly class EmbeddingStatusProvider implements StatusProviderInterface
{
    private const LABELS = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_reports.xlf:';

    public function __construct(
        private EmbeddingProviderInterface $embeddingProvider,
        private EmbeddingSchema $schema,
        private EmbeddingRepository $repository,
        private LanguageServiceFactory $languageServiceFactory,
    ) {
    }

    public function getLabel(): string
    {
        return $this->translate('label');
    }

    /**
     * @return list<Status>
     */
    public function getStatus(): array
    {
        return [$this->status()];
    }

    private function status(): Status
    {
        if ($this->embeddingProvider instanceof UnavailableEmbeddingProvider) {
            return $this->create('unavailable', 'missingAim', ContextualFeedbackSeverity::INFO);
        }
        if (!$this->schema->databaseSupportsVectors()) {
            return $this->create('unavailable', 'unsupportedDatabase', ContextualFeedbackSeverity::INFO, $this->schema->databaseVersion());
        }
        if (!$this->schema->tableExists()) {
            return $this->create('incomplete', 'missingTable', ContextualFeedbackSeverity::WARNING, EmbeddingSchema::TABLE);
        }

        $dimensions = $this->schema->vectorColumnDimensions();
        if ($dimensions === null) {
            return $this->create('incomplete', 'missingColumn', ContextualFeedbackSeverity::WARNING);
        }
        if ($dimensions !== $this->embeddingProvider->dimensions()) {
            return $this->create(
                'incomplete',
                'otherDimensions',
                ContextualFeedbackSeverity::ERROR,
                $dimensions,
                $this->embeddingProvider->dimensions(),
                EmbeddingSchema::TABLE,
                EmbeddingSchema::VECTOR_COLUMN,
            );
        }

        $model = $this->embeddingProvider->model();
        $missing = $this->repository->countRecordsWithoutEmbedding($model);
        if ($missing > 0) {
            return $this->create('incomplete', 'missingEmbeddings', ContextualFeedbackSeverity::WARNING, $missing, $model);
        }

        return $this->create('complete', 'allEmbedded', ContextualFeedbackSeverity::OK, $this->repository->countRecords($model), $model);
    }

    private function create(string $value, string $message, ContextualFeedbackSeverity $severity, string|int ...$arguments): Status
    {
        return new Status(
            $this->translate('title'),
            $this->translate('value.' . $value),
            sprintf($this->translate('message.' . $message), ...$arguments),
            $severity,
        );
    }

    private function translate(string $key): string
    {
        return $this->languageService()->sL(self::LABELS . $key);
    }

    private function languageService(): LanguageService
    {
        return $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null);
    }
}
