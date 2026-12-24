<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Feature switches of the site set, read from the site of the current request.
 *
 * The defaults match the set and apply wherever there is no site, for example
 * on the command line, or the site has no value for a setting.
 */
final class FeatureSettings
{
    public const RANKING_FACTOR = 'kesearchExtended.rankingFactor.enabled';
    public const SYNONYMS = 'kesearchExtended.synonyms.enabled';

    private const DEFAULTS = [
        self::RANKING_FACTOR => true,
        self::SYNONYMS => true,
    ];

    public function isRankingFactorEnabled(): bool
    {
        return $this->isEnabled(self::RANKING_FACTOR);
    }

    public function isSynonymsEnabled(): bool
    {
        return $this->isEnabled(self::SYNONYMS);
    }

    /**
     * @param key-of<self::DEFAULTS> $key
     */
    private function isEnabled(string $key): bool
    {
        return (bool)($this->getCurrentSite()?->getSettings()->get($key) ?? self::DEFAULTS[$key]);
    }

    private function getCurrentSite(): ?Site
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;

        return $site instanceof Site ? $site : null;
    }
}
