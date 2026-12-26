<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AnswerScriptTest extends FunctionalTestCase
{
    private const BASE = 'https://answer.example.com/';
    private const SCRIPT = '#<script src="/typo3conf/ext/xima_typo3_kesearch_extended/Resources/Public/JavaScript/answer\.js\?\d+" type="module"></script>#';
    private const STYLESHEET = '#<link rel="stylesheet" href="/typo3conf/ext/xima_typo3_kesearch_extended/Resources/Public/Css/answer\.css\?\d+"#';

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
        $this->writeSite(['xima/kesearch-extended-answer'], true);

        $html = $this->render('search');
        self::assertMatchesRegularExpression(self::SCRIPT, $html);
        self::assertMatchesRegularExpression(self::STYLESHEET, $html);
        self::assertStringContainsString(
            '<div hidden data-kesearch-extended-answer data-label-heading="AI-generated answer"'
            . ' data-label-ask="Answer the search with AI" data-label-sources="Sources"'
            . ' data-label-writing="The answer is being written…"'
            . ' data-label-done="The answer is complete. It may contain mistakes, check the sources."'
            . ' data-label-no-question="Enter a search first."'
            . ' data-label-question-too-long="The search is too long for an answer. Shorten it and try again."'
            . ' data-label-limit-reached="Too many questions right now. Try again later."'
            . ' data-label-no-sources="No content of this website answers the search."'
            . ' data-label-failed="No answer is available right now. Try again later."></div>',
            $html
        );
        self::assertDoesNotMatchRegularExpression('#<script(?![^>]*\ssrc=)[^>]*>#', $html);
        self::assertStringContainsString(
            'data-label-heading="KI-generierte Antwort" data-label-ask="Suche mit KI beantworten"',
            $this->render('de/suche')
        );
    }

    #[Test]
    public function addsNothingWhileAnswersAreSwitchedOff(): void
    {
        $this->writeSite(['xima/kesearch-extended-answer'], false);

        $this->assertNoAnswerAssets($this->render('search'));
    }

    #[Test]
    public function addsNothingWithoutTheSet(): void
    {
        $this->writeSite([], true);

        $this->assertNoAnswerAssets($this->render('search'));
    }

    private function assertNoAnswerAssets(string $html): void
    {
        self::assertStringContainsString('page content', $html);
        self::assertStringNotContainsString('answer', $html);
    }

    private function render(string $path): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::BASE . $path));
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }

    /**
     * @param list<string> $sets
     */
    private function writeSite(array $sets, bool $enabled): void
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('answer', [
            'base' => self::BASE,
            'rootPageId' => 1,
            'dependencies' => ['tpwd/ke_search', 'xima/kesearch-extended', ...$sets],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $siteWriter->writeSettings('answer', ['kesearchExtended' => ['answer' => ['enabled' => $enabled]]]);
        $this->get(CacheManager::class)->flushCaches();
        file_put_contents(
            Environment::getConfigPath() . '/sites/answer/setup.typoscript',
            "page = PAGE\npage.10 = TEXT\npage.10.value = page content\n"
        );
    }
}
