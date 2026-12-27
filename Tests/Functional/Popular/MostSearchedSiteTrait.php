<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Popular;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Sites for Tests/Functional/Fixtures/most-searched.csv, search statistics
 * relative to the current time and the links of the rendered element.
 */
trait MostSearchedSiteTrait
{
    private const SECONDS_PER_DAY = 86400;

    /**
     * @param list<int> $daysAgo one search on each of these days
     */
    private function search(string $phrase, array $daysAgo, int $searchesPerDay = 1, int $hits = 1, int $language = 0, int $startingPoint = 20): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_search');
        $now = time();
        foreach ($daysAgo as $day) {
            for ($search = 0; $search < $searchesPerDay; $search++) {
                $connection->insert('tx_kesearch_stat_search', [
                    'pid' => $startingPoint,
                    'searchphrase' => $phrase,
                    'tstamp' => $now - $day * self::SECONDS_PER_DAY - $search,
                    'hits' => $hits,
                    'language' => $language,
                ]);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function links(string $url, ?InternalRequestContext $context = null): array
    {
        preg_match_all('#<li><a href="[^"]*">([^<]*)</a></li>#', $this->render($url, $context), $matches);

        return $matches[1];
    }

    private function render(string $url, ?InternalRequestContext $context = null): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($url), $context);
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeSite(string $identifier, int $rootPageId, string $base, array $settings, string $typoScript = ''): void
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write($identifier, [
            'base' => $base,
            'rootPageId' => $rootPageId,
            'dependencies' => ['tpwd/ke_search', 'xima/kesearch-extended'],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $settingsTree = [];
        foreach ($settings as $path => $value) {
            $settingsTree = ArrayUtility::setValueByPath($settingsTree, $path, $value, '.');
        }
        $siteWriter->writeSettings($identifier, $settingsTree);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        $this->get(CacheManager::class)->getCache('typoscript')->flush();
        file_put_contents(
            Environment::getConfigPath() . '/sites/' . $identifier . '/setup.typoscript',
            "page = PAGE\npage.10 = CONTENT\npage.10.table = tt_content\npage.10.select.orderBy = sorting\n" . $typoScript . "\n"
        );
    }
}
