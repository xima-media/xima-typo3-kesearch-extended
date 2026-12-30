<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * @internal
 */
final readonly class PageRankingExporter implements RecordExporter
{
    private const TABLE = 'pages';

    public function __construct(
        private ManagedRecordRepository $repository,
        private SiteFinder $siteFinder,
    ) {
    }

    public function export(ExportContext $context): array
    {
        $pages = [];
        foreach ($this->repository->findRankedPages() as $page) {
            $uid = (int)$page['uid'];
            if ($context->isLinked(self::TABLE, $uid) || !$this->isPageOfSite($uid, $context)) {
                continue;
            }
            // A project file would replace what a set says about the page.
            if ($context->isRankedByFile($uid)) {
                $context->skip('ranking of page ' . $uid, 'a file already sets its factor.');
                continue;
            }
            $factor = (float)$page[RankingField::FACTOR];
            $error = RankingField::validate($factor, self::TABLE);
            if ($error !== '') {
                $context->skip('ranking of page ' . $uid, $error);
                continue;
            }
            $pages[$context->page($uid)] = $factor;
            $context->exported(self::TABLE, $uid, (string)$uid);
        }

        return $pages === [] ? [] : ['pages' => $pages];
    }

    private function isPageOfSite(int $pageId, ExportContext $context): bool
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId)->getIdentifier() === $context->site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }
}
