<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Integration;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;

/**
 * The exporting site with root page 1 and the consuming site with root page
 * 50 of Tests/Functional/Fixtures/index-export.csv.
 */
trait ExportSiteTrait
{
    private const EXPORT_BASE = 'https://export.example.com/';

    private const TOKEN_ENV = 'KESEARCH_EXTENDED_TEST_EXPORT_TOKENS';

    /**
     * @param array<string, mixed> $exportSettings
     */
    private function writeExportSite(array $exportSettings): void
    {
        $this->writeSite('export', self::EXPORT_BASE, 1, ['kesearchExtended' => ['export' => $exportSettings]]);
    }

    private function writeConsumerSite(): void
    {
        $this->writeSite('consumer', 'https://consumer.example.com/', 50, []);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeSite(string $identifier, string $base, int $rootPageId, array $settings): void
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
        $siteWriter->writeSettings($identifier, $settings);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        file_put_contents(Environment::getConfigPath() . '/sites/' . $identifier . '/setup.typoscript', "page = PAGE\npage.10 = TEXT\npage.10.value = Page\n");
    }
}
