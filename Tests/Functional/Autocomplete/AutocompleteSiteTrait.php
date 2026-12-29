<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use Xima\XimaTypo3KesearchExtended\Autocomplete\AutocompleteMiddleware;

/**
 * Sites for Tests/Functional/Fixtures/autocomplete.csv and requests to their autocomplete endpoint.
 */
trait AutocompleteSiteTrait
{
    /**
     * @return list<array{title: string, type: string, url: string, pinned: bool}>
     */
    private function suggest(string $url, string $term, ?InternalRequestContext $context = null): array
    {
        return $this->complete($url, $term, $context)['records'];
    }

    /**
     * @return list<string>
     */
    private function phrases(string $url, string $term, ?InternalRequestContext $context = null): array
    {
        return $this->complete($url, $term, $context)['phrases'];
    }

    /**
     * @return array<mixed>
     */
    private function complete(string $url, string $term, ?InternalRequestContext $context): array
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest($url))->withQueryParameter(AutocompleteMiddleware::PARAMETER, $term),
            $context
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['records', 'phrases'], array_keys($body));

        return $body;
    }

    /**
     * @return list<string>
     */
    private function titles(string $url, string $term, ?InternalRequestContext $context = null): array
    {
        return array_column($this->suggest($url, $term, $context), 'title');
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeSite(string $identifier, int $rootPageId, string $base, array $settings): void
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
        file_put_contents(
            Environment::getConfigPath() . '/sites/' . $identifier . '/setup.typoscript',
            "page = PAGE\npage.10 = TEXT\npage.10.value = page content\n"
        );
    }
}
