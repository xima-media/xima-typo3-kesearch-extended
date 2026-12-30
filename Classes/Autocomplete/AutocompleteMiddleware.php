<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Autocomplete;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Xima\XimaTypo3KesearchExtended\Ai\Autocomplete\SemanticRecordSuggestions;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedResults;

/**
 * Answers any page URL of a site with the parameter below with suggestions as
 * JSON, after site, language, frontend user and TypoScript are resolved.
 *
 * @internal
 */
final readonly class AutocompleteMiddleware implements MiddlewareInterface
{
    public const PARAMETER = 'tx_ximatypo3kesearchextended_autocomplete';

    private const MAX_TERM_LENGTH = 100;
    private const MAX_SUGGESTIONS = 50;

    public function __construct(
        private FeatureSettings $featureSettings,
        private RecordSuggestionFinder $recordSuggestionFinder,
        private SemanticRecordSuggestions $semanticRecordSuggestions,
        private SearchPhraseFinder $searchPhraseFinder,
        private PinnedResults $pinnedResults,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $term = $request->getQueryParams()[self::PARAMETER] ?? null;
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!is_string($term) || !$site instanceof Site || !$language instanceof SiteLanguage || !$this->featureSettings->isAutocompleteEnabled($site)) {
            return $handler->handle($request);
        }

        $records = [];
        $phrases = [];
        $term = trim((string)preg_replace('/\s+/u', ' ', $term));
        $startingPoints = $this->featureSettings->getAutocompleteStartingPoints($site);
        $termLength = mb_strlen($term);
        if ($startingPoints !== [] && $termLength >= max(1, $this->featureSettings->getAutocompleteMinLength($site)) && $termLength <= self::MAX_TERM_LENGTH) {
            $limit = min(max(1, $this->featureSettings->getAutocompleteMaxSuggestions($site)), self::MAX_SUGGESTIONS);
            $pinned = $this->pinnedResults->find($term, $startingPoints, $language->getLanguageId(), site: $site);
            $records = $this->recordSuggestionFinder->find($term, $startingPoints, $language->getLanguageId(), $limit, $request, $pinned);
            if ($this->featureSettings->isAutocompleteSemanticEnabled($site)) {
                $records = $this->semanticRecordSuggestions->addTo($records, $term, $startingPoints, $language->getLanguageId(), $limit, $request);
            }
            if ($this->featureSettings->isAutocompletePhrasesEnabled($site)) {
                $phrases = $this->searchPhraseFinder->find(
                    $term,
                    $startingPoints,
                    $language->getLanguageId(),
                    $limit,
                    $this->featureSettings->getAutocompletePhrasesMinDays($site),
                    $this->featureSettings->getAutocompletePhrasesBlocklist($site),
                );
            }
        }

        return new JsonResponse(['records' => $records, 'phrases' => $phrases], 200, ['Cache-Control' => 'no-store']);
    }
}
