<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AutocompleteScriptTest extends FunctionalTestCase
{
    private const BASE = 'https://autocomplete.example.com/';
    private const SCRIPT = '#<script src="/typo3conf/ext/xima_typo3_kesearch_extended/Resources/Public/JavaScript/autocomplete\.js\?\d+" type="module"></script>#';
    private const STYLESHEET = '#<link rel="stylesheet" href="/typo3conf/ext/xima_typo3_kesearch_extended/Resources/Public/Css/autocomplete\.css\?\d+"#';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/autocomplete.csv');
    }

    #[Test]
    public function addsScriptStylesheetAndTranslatedTextsWithoutInlineScript(): void
    {
        $this->writeSite(['xima/kesearch-extended-autocomplete'], ['enabled' => true, 'minLength' => 4]);

        $html = $this->render('search');
        self::assertMatchesRegularExpression(self::SCRIPT, $html);
        self::assertMatchesRegularExpression(self::STYLESHEET, $html);
        self::assertStringContainsString(
            '<div hidden data-kesearch-extended-autocomplete data-min-length="4" data-label-none="No suggestions"'
            . ' data-label-one="1 suggestion, use the arrow keys to choose it"'
            . ' data-label-many="%d suggestions, use the arrow keys to choose one"'
            . ' data-label-listbox="Suggestions" data-label-phrases="Search phrases" data-label-records="Results" data-label-pinned="Recommended"></div>',
            $html
        );
        self::assertDoesNotMatchRegularExpression('#<script(?![^>]*\ssrc=)[^>]*>#', $html);
        self::assertStringContainsString(
            'data-label-listbox="Vorschläge" data-label-phrases="Suchbegriffe" data-label-records="Ergebnisse" data-label-pinned="Empfohlen"',
            $this->render('de/suche')
        );
    }

    #[Test]
    public function addsNothingWhileAutocompleteIsSwitchedOff(): void
    {
        $this->writeSite(['xima/kesearch-extended-autocomplete'], ['enabled' => false]);

        $this->assertNoAutocompleteAssets($this->render('search'));
    }

    #[Test]
    public function addsNothingWithoutTheSet(): void
    {
        $this->writeSite([], ['enabled' => true]);

        $this->assertNoAutocompleteAssets($this->render('search'));
    }

    private function assertNoAutocompleteAssets(string $html): void
    {
        self::assertStringContainsString('page content', $html);
        self::assertStringNotContainsString('autocomplete', $html);
    }

    private function render(string $path): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::BASE . $path));
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }

    /**
     * @param list<string> $sets
     * @param array<string, mixed> $autocompleteSettings
     */
    private function writeSite(array $sets, array $autocompleteSettings): void
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('autocomplete', [
            'base' => self::BASE,
            'rootPageId' => 1,
            'dependencies' => ['tpwd/ke_search', 'xima/kesearch-extended', ...$sets],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $siteWriter->writeSettings('autocomplete', ['kesearchExtended' => ['autocomplete' => $autocompleteSettings]]);
        $this->get(CacheManager::class)->flushCaches();
        file_put_contents(
            Environment::getConfigPath() . '/sites/autocomplete/setup.typoscript',
            "page = PAGE\npage.10 = TEXT\npage.10.value = page content\n"
        );
    }
}
