<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Popular;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Page\PageInformation;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingConfiguration;
use Xima\XimaTypo3KesearchExtended\Ai\Hybrid\SemanticSearch;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Autocomplete\RecordSuggestionFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;
use Xima\XimaTypo3KesearchExtended\Suggestion\PageProtection;

/**
 * Finds the pages closest in meaning to the current one by the stored
 * embeddings of the index, so no request goes to the AI provider.
 *
 * Page rows that may hold restricted content are neither compared nor found,
 * and an embedding only counts while it belongs to the current text of its
 * row: otherwise text a visitor may not read could choose the links.
 *
 * The rows carry the access of the last indexing run, so the caller has to
 * check every page live.
 *
 * @internal
 */
final readonly class RelatedPages
{
    /**
     * More than an element can list, because some may not be visible any more.
     */
    private const MAX_CANDIDATES = 200;

    public function __construct(
        private FeatureSettings $featureSettings,
        private SiteStartingPoints $siteStartingPoints,
        private RecordSuggestionFinder $recordSuggestionFinder,
        private PageProtection $pageProtection,
        private EmbeddingConfiguration $embeddingConfiguration,
        private EmbeddingRepository $embeddingRepository,
        private SemanticSearch $semanticSearch,
        private PageLinks $pageLinks,
        private Context $context,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<int> uids of pages in the default language, the most similar first
     */
    public function find(Site $site, int $languageId, ServerRequestInterface $request): array
    {
        $startingPoints = $this->siteStartingPoints->inside($site, $this->featureSettings->getRelatedStartingPoints($site));
        $pageInformation = $request->getAttribute('frontend.page.information');
        if ($startingPoints === [] || !$pageInformation instanceof PageInformation) {
            return [];
        }
        $this->limitPageCache($site, $startingPoints, $languageId, $request);

        $scope = implode(' AND ', [
            $this->recordSuggestionFinder->visibilityCondition($startingPoints, $languageId),
            PageProtection::condition($this->pageProtection->read()),
            "type = 'page'",
            EmbeddingRepository::IS_CURRENT,
        ]);
        $isCurrentPage = sprintf("targetpid = '%d'", $pageInformation->getId());

        try {
            return $this->findNearest($scope . ' AND ' . $isCurrentPage, $scope . ' AND NOT ' . $isCurrentPage);
        } catch (InvalidFieldNameException) {
            // The vector column exists only once embeddings have been calculated.
            return [];
        } catch (DbalException $exception) {
            $this->logger->warning('The related pages could not be found.', ['exception' => $exception]);

            return [];
        }
    }

    /**
     * @return list<int>
     * @throws DbalException
     */
    private function findNearest(string $currentPageCondition, string $candidateCondition): array
    {
        $model = $this->embeddingConfiguration->model();
        $vectors = $this->embeddingRepository->findVectors($model, $currentPageCondition);
        if ($vectors === []) {
            return [];
        }
        $nearest = $this->semanticSearch->nearest(
            new Embedding($this->average($vectors), $model),
            $candidateCondition,
            self::MAX_CANDIDATES,
            $this->embeddingConfiguration->semanticMaxDistance(),
        );

        return $nearest === [] ? [] : $this->embeddingRepository->findTargetPages($nearest, $candidateCondition);
    }

    /**
     * @param non-empty-list<list<float>> $vectors
     * @return list<float>
     */
    private function average(array $vectors): array
    {
        $count = count($vectors);

        return array_map(
            static fn (int $dimension): float => array_sum(array_column($vectors, $dimension)) / $count,
            array_keys($vectors[0]),
        );
    }

    /**
     * Also without a list yet, so it appears after the next run of the indexer
     * and of the command for the embeddings.
     *
     * @param list<int> $startingPoints
     */
    private function limitPageCache(Site $site, array $startingPoints, int $languageId, ServerRequestInterface $request): void
    {
        $cacheCollector = $request->getAttribute('frontend.cache.collector');
        if (!$cacheCollector instanceof CacheDataCollector) {
            return;
        }
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $lifetime = $this->featureSettings->getRelatedCacheLifetime($site);
        $nextChange = $this->pageLinks->findNextIndexChange($startingPoints, $languageId, $now);
        if ($nextChange !== null) {
            $lifetime = min($lifetime, max(1, $nextChange - $now));
        }
        $cacheCollector->restrictMaximumLifetime($lifetime);
    }
}
