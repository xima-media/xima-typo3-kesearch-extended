<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Quality;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;

/**
 * The folder with the index of a site can lie outside of the site, so the page
 * of an expectation does not always tell which site it belongs to.
 *
 * @internal
 */
final readonly class ExpectationSites
{
    public function __construct(
        private SiteFinder $siteFinder,
        private FeatureSettings $featureSettings,
        private ManagedRecordRepository $managedRecordRepository,
    ) {
    }

    /**
     * @param list<Expectation> $expectations
     * @return array<int, Site> by uid of the expectation, those without a site are missing
     */
    public function findSites(array $expectations): array
    {
        $allSites = $this->siteFinder->getAllSites();
        $identifiers = [];
        foreach ($this->managedRecordRepository->findTracking(ExpectationRepository::TABLE) as $row) {
            if ($row['source_file'] !== '') {
                $identifiers[(int)$row['record_uid']] = (string)$row['site'];
            }
        }

        $sites = [];
        foreach ($expectations as $expectation) {
            $site = $allSites[$identifiers[$expectation->uid] ?? ''] ?? $this->findByPage($expectation->pageId, $allSites);
            if ($site instanceof Site) {
                $sites[$expectation->uid] = $site;
            }
        }

        return $sites;
    }

    /**
     * @param array<string, Site> $allSites
     */
    private function findByPage(int $pageId, array $allSites): ?Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            $storingSites = array_values(array_filter(
                $allSites,
                fn (Site $site): bool => $pageId > 0 && $this->featureSettings->getStoragePid($site) === $pageId,
            ));

            return count($storingSites) === 1 ? $storingSites[0] : null;
        }
    }
}
