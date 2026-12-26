<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use Psr\Http\Message\ServerRequestInterface;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Lib\SearchHelper;
use Tpwd\KeSearch\Service\SearchService;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Query\ResultUrlBuilder;

/**
 * Finds the sources of an answer with the search of ke_search, so the keyword
 * and semantic results pass the same restrictions as the result list: user
 * groups, start and end time and language of the context, and the starting
 * points. Only starting points of the setting that lie inside the site of the
 * request count.
 *
 * Only records of the source types of the setting are used. A page record
 * links to its page, and no link is built to a page the visitor may not open,
 * so page access is checked live. Content elements and news are looked up
 * live as well. Records of other types only carry the access of the last
 * indexing run.
 */
final readonly class AnswerSourceFinder
{
    /**
     * Results of other types and without a link are skipped, so more are fetched.
     */
    private const CANDIDATES_PER_SOURCE = 4;

    public function __construct(
        private FeatureSettings $featureSettings,
        private SearchService $searchService,
        private SiteFinder $siteFinder,
        private ResultUrlBuilder $resultUrlBuilder,
        private SourceRecordAccess $sourceRecordAccess,
    ) {
    }

    /**
     * @return list<AnswerSource> the best results first
     */
    public function find(string $question, ServerRequestInterface $request): array
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !$this->hasSearchWord($question)) {
            return [];
        }
        $startingPoints = $this->startingPointsInside($site);
        if ($startingPoints === []) {
            return [];
        }

        $maxSources = $this->featureSettings->getAnswerMaxSources($site);
        $maxLength = $this->featureSettings->getAnswerMaxSourceLength($site);
        $types = $this->featureSettings->getAnswerSourceTypes($site);
        $sources = [];
        foreach ($this->search($question, $startingPoints, $maxSources * self::CANDIDATES_PER_SOURCE, $request) as $row) {
            if (count($sources) >= $maxSources) {
                break;
            }
            $type = explode(':', (string)$row['type'])[0];
            if (!in_array($type, $types, true)
                || ($this->sourceRecordAccess->checksLive($type) && !$this->sourceRecordAccess->isVisible($type, $row))
            ) {
                continue;
            }
            $url = $this->resultUrlBuilder->build($row, $request);
            if ($url === '') {
                continue;
            }
            $sources[] = new AnswerSource(
                trim((string)$row['title']),
                $url,
                mb_substr(trim((string)$row['content']), 0, $maxLength),
            );
        }

        return $sources;
    }

    /**
     * Without a word of the minimum length ke_search searches without a search
     * word and returns every record.
     */
    private function hasSearchWord(string $question): bool
    {
        $minimumLength = (int)SearchHelper::getExtConf()['searchWordLength'];
        foreach (preg_split('/\s+/u', $question) ?: [] as $word) {
            if (mb_strlen(trim($word, '+-~<>*|"')) >= $minimumLength) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<int>
     */
    private function startingPointsInside(Site $site): array
    {
        return array_values(array_filter(
            $this->featureSettings->getAnswerStartingPoints($site),
            function (int $pageId) use ($site): bool {
                try {
                    return $this->siteFinder->getSiteByPageId($pageId)->getIdentifier() === $site->getIdentifier();
                } catch (SiteNotFoundException) {
                    return false;
                }
            },
        ));
    }

    /**
     * The features of this extension read the site settings from the global
     * request, which the frontend sets only after all middlewares.
     *
     * @param list<int> $startingPoints
     * @return list<array<string, mixed>>
     */
    private function search(string $question, array $startingPoints, int $limit, ServerRequestInterface $request): array
    {
        $globalRequest = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $GLOBALS['TYPO3_REQUEST'] = $request;
        try {
            return array_values($this->searchService->search(new SearchRequest(
                searchWord: $question,
                startingPoints: implode(',', $startingPoints),
                limit: $limit,
                conf: [
                    'resultsPerPage' => $limit,
                    'filters' => '',
                    'hiddenfilters' => '',
                    'sortByAdmin' => 'score desc',
                    'sortWithoutSearchword' => 'sortdate desc',
                ],
                request: $request,
            ))->getResults());
        } finally {
            if ($globalRequest === null) {
                unset($GLOBALS['TYPO3_REQUEST']);
            } else {
                $GLOBALS['TYPO3_REQUEST'] = $globalRequest;
            }
        }
    }
}
