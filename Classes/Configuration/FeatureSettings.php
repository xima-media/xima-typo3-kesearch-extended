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
    public const BOOST_KEYWORDS = 'kesearchExtended.boostKeywords.enabled';
    public const BOOST_KEYWORDS_WEIGHT = 'kesearchExtended.boostKeywords.weight';

    private const DEFAULTS = [
        self::RANKING_FACTOR => true,
        self::SYNONYMS => true,
        self::BOOST_KEYWORDS => false,
        self::BOOST_KEYWORDS_WEIGHT => 2.0,
    ];

    public function isRankingFactorEnabled(): bool
    {
        return (bool)$this->get(self::RANKING_FACTOR);
    }

    public function isSynonymsEnabled(): bool
    {
        return (bool)$this->get(self::SYNONYMS);
    }

    public function isBoostKeywordsEnabled(): bool
    {
        return (bool)$this->get(self::BOOST_KEYWORDS);
    }

    public function getBoostKeywordsWeight(): float
    {
        return (float)$this->get(self::BOOST_KEYWORDS_WEIGHT);
    }

    /**
     * @param key-of<self::DEFAULTS> $key
     */
    private function get(string $key): mixed
    {
        return $this->getCurrentSite()?->getSettings()->get($key) ?? self::DEFAULTS[$key];
    }

    private function getCurrentSite(): ?Site
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;

        return $site instanceof Site ? $site : null;
    }
}
