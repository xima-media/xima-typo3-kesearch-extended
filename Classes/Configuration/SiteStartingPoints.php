<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Starting points of a site setting count only inside that site, so a setting
 * cannot reach the index of another site.
 *
 * @internal
 */
final readonly class SiteStartingPoints
{
    public function __construct(
        private SiteFinder $siteFinder,
    ) {
    }

    /**
     * @param list<int> $pageIds
     * @return list<int>
     */
    public function inside(Site $site, array $pageIds): array
    {
        return array_values(array_filter(
            $pageIds,
            function (int $pageId) use ($site): bool {
                try {
                    return $this->siteFinder->getSiteByPageId($pageId)->getIdentifier() === $site->getIdentifier();
                } catch (SiteNotFoundException) {
                    return false;
                }
            },
        ));
    }
}
