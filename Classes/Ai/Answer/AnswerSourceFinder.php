<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\SiteStartingPoints;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;
use Xima\XimaTypo3KesearchExtended\Query\ResultUrlBuilder;

/**
 * Finds the sources of an answer with the search of ke_search, so the keyword
 * and semantic results pass the same restrictions as the result list: user
 * groups, start and end time and language of the context, and the starting
 * points. Only starting points of the setting that lie inside the site of the
 * request count.
 *
 * Only records of the source types of the setting are used. Pages, content
 * elements and news are checked live, see SourceRecordAccess. Records of other
 * types only carry the access of the last indexing run. Page records that may
 * hold restricted content are never used, see PageProtection.
 *
 * @internal
 */
final readonly class AnswerSourceFinder
{
    /**
     * Results without access or a link are skipped, so more are fetched.
     */
    private const CANDIDATES_PER_SOURCE = 4;

    public function __construct(
        private FeatureSettings $featureSettings,
        private IndexSearch $indexSearch,
        private SiteStartingPoints $siteStartingPoints,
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
        if (!$site instanceof Site) {
            return [];
        }
        $startingPoints = $this->siteStartingPoints->inside($site, $this->featureSettings->getAnswerStartingPoints($site));

        $maxSources = $this->featureSettings->getAnswerMaxSources($site);
        $maxLength = $this->featureSettings->getAnswerMaxSourceLength($site);
        $types = $this->featureSettings->getAnswerSourceTypes($site);
        $sources = [];
        $candidates = $this->indexSearch->search(
            $question,
            $startingPoints,
            $maxSources * self::CANDIDATES_PER_SOURCE,
            $request,
            recordTypes: $types,
            withoutRestrictedContent: true,
        );
        foreach ($candidates as $row) {
            if (count($sources) >= $maxSources) {
                break;
            }
            $type = explode(':', (string)$row['type'])[0];
            if ($this->sourceRecordAccess->checksLive($type) && !$this->sourceRecordAccess->isVisible($type, $row)) {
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
}
