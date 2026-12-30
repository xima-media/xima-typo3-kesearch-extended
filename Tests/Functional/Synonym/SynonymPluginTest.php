<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Synonym;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;

/**
 * Searches through the result list plugin of ke_search, which builds its
 * search words in another place than SearchService.
 */
final class SynonymPluginTest extends FunctionalTestCase
{
    use SearchIndexTrait;

    private const BASE = 'https://synonyms.example.com/';

    private const SEARCH_WORDS = ['notebook', 'portable computer', 'pc', 'pc desk', 'cycling', 'bicycle', 'inbox', 'laptop', 'docking -notebook'];

    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/synonyms.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/plugin.csv');
        $this->get(SiteWriter::class)->write('synonyms', [
            'base' => self::BASE,
            'rootPageId' => 1,
            'dependencies' => ['typo3/fluid-styled-content', 'tpwd/ke_search', 'xima/kesearch-extended'],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        file_put_contents(
            Environment::getConfigPath() . '/sites/synonyms/setup.typoscript',
            "page = PAGE\npage.10 < styles.content.get\n"
        );
    }

    protected function tearDown(): void
    {
        $this->get(Context::class)->setAspect('language', new LanguageAspect(0));
        parent::tearDown();
    }

    #[Test]
    public function pluginAndSearchServiceReturnTheSameResults(): void
    {
        foreach (['search' => 0, 'de/suche' => 1] as $path => $languageId) {
            foreach (self::SEARCH_WORDS as $searchWord) {
                $pluginTitles = $this->pluginTitles($path, $searchWord);
                $this->get(Context::class)->setAspect('language', new LanguageAspect($languageId));

                self::assertSame(array_keys($this->searchScores($searchWord)), $pluginTitles, $languageId . ': ' . $searchWord);
            }
        }

        self::assertContains('Office laptop', $this->pluginTitles('search', 'notebook'));
        self::assertContains('Reisebegleiter', $this->pluginTitles('de/suche', 'laptop'));
    }

    #[Test]
    public function statisticsKeepTheTypedSearchWord(): void
    {
        $this->pluginTitles('search', 'notebook');
        $this->pluginTitles('search', 'pc');

        self::assertSame(['notebook', 'pc'], $this->column('tx_kesearch_stat_search', 'searchphrase'));
        self::assertSame(['notebook', 'pc'], $this->column('tx_kesearch_stat_word', 'word'));
    }

    #[Test]
    public function statisticsKeepNoOperatorsAndShortWordsOnlyInQuotes(): void
    {
        foreach (['laptop -refurbished', 'day of the open door', '"day of the open door"'] as $searchWord) {
            $this->pluginTitles('search', $searchWord);
        }

        self::assertSame(
            ['laptop refurbished', 'open door', 'day of the open door'],
            $this->column('tx_kesearch_stat_search', 'searchphrase'),
        );
    }

    /**
     * @return list<string>
     */
    private function pluginTitles(string $path, string $searchWord): array
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE . $path))->withQueryParameter('tx_kesearch_pi1[sword]', $searchWord)
        );
        self::assertSame(200, $response->getStatusCode());
        preg_match_all('#<span class="result-title">(.*?)</span>#s', (string)$response->getBody(), $matches);

        return array_map(static fn (string $title): string => trim(html_entity_decode(strip_tags($title))), $matches[1]);
    }

    /**
     * @return list<string>
     */
    private function column(string $table, string $column): array
    {
        return array_map(
            strval(...),
            $this->getConnectionPool()->getConnectionForTable($table)->select([$column], $table, [], [], ['uid' => 'ASC'])->fetchFirstColumn()
        );
    }
}
