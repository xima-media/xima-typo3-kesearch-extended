<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Suggestion\SpellingCorrector;
use Xima\XimaTypo3KesearchExtended\Suggestion\Vocabulary;

final class SpellingTest extends FunctionalTestCase
{
    private const BASE = 'https://spelling.example.com/';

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/spelling.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/plugin.csv');
    }

    #[Test]
    public function vocabularyHoldsOnlyWordsAnAnonymousVisitorCanFind(): void
    {
        self::assertStringContainsString('Stored 42 words from 12 index records', $this->buildVocabulary());

        $words = $this->vocabulary();
        self::assertSame(['records' => 2, 'endtime' => 0], $words['20:0:notebook']);
        self::assertSame(['records' => 1, 'endtime' => 2000000000], $words['20:0:lantern']);
        self::assertSame(['records' => 1, 'endtime' => 0], $words['20:1:notizbuch']);
        self::assertSame(['records' => 1, 'endtime' => 0], $words['20:-1:desktop']);
        self::assertSame(['records' => 1, 'endtime' => 0], $words['30:0:quarterly']);
        self::assertSame(['records' => 1, 'endtime' => 0], $words['40:0:gardening']);
        self::assertSame(['records' => 1, 'endtime' => 0], $words['50:0:calendar']);
        foreach (['confidential', 'roadmap', 'members', 'upcoming', 'keyboard', 'expired', 'monitor', 'team', 'secret', 'password', 'welcome', 'hidden', 'budget'] as $hiddenWord) {
            self::assertSame([], array_filter(array_keys($words), static fn (string $key): bool => str_ends_with($key, ':' . $hiddenWord)), $hiddenWord);
        }
        self::assertArrayNotHasKey('20:0:bag', $words, 'Words below the minimum length of ke_search are left out');
        self::assertArrayHasKey('20:0:fourteen', $words);
    }

    #[Test]
    public function rebuildingReplacesTheVocabulary(): void
    {
        $this->buildVocabulary();
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')->update('tx_kesearch_index', ['content' => 'The notebook show'], ['uid' => 1]);

        self::assertStringContainsString('Stored 41 words from 12 index records', $this->buildVocabulary());
        $words = $this->vocabulary();
        self::assertArrayNotHasKey('20:0:every', $words);
        self::assertArrayHasKey('20:0:show', $words);
        self::assertSame(['records' => 2, 'endtime' => 0], $words['20:0:notebook']);
    }

    #[Test]
    public function correctsUnknownWordsWithTheClosestWordOfTheStartingPoints(): void
    {
        $this->buildVocabulary();
        $corrector = $this->createCorrector();

        self::assertSame('Notebook', $corrector->correct('Notebok', [20], 0));
        self::assertSame('Notebook', $corrector->correct('Notebuk', [20], 0), 'Two changes in a longer word');
        self::assertSame('NOTEBOOK fair', $corrector->correct('NOTEBOK fiar', [20], 0));
        self::assertSame('notebook bag', $corrector->correct('notebok bag', [20], 0));
        self::assertSame('Notizbuch', $corrector->correct('Notizbch', [20], 1));
        self::assertSame('notebook', $corrector->correct('ontebook', [20], 0), 'Swapped first letters');
        self::assertNull($corrector->correct('motebook', [20], 0), 'A wrong first letter is not corrected');
        self::assertSame('desktop', $corrector->correct('desktpo', [20], 1));
        self::assertNull($corrector->correct('notebook fair', [20], 0), 'Known words stay');
        self::assertNull($corrector->correct('notizbch', [20], 0), 'Other languages are ignored');
        self::assertNull($corrector->correct('gardning', [20], 0), 'Other starting points are ignored');
        self::assertSame('gardening', $corrector->correct('gardning', [20, 40], 0));
        self::assertNull($corrector->correct('nxtxbxok', [20], 0), 'Too far away');
        self::assertNull($corrector->correct('confidentail roadmpa keybord monitr secrte pasword', [20, 30], 0));
    }

    #[Test]
    public function correctsPhrasesOfUpToTenWords(): void
    {
        $this->buildVocabulary();
        $corrector = $this->createCorrector();

        self::assertSame(str_repeat('fair ', 9) . 'notebook', $corrector->correct(str_repeat('fair ', 9) . 'notebok', [20], 0));
        self::assertNull($corrector->correct(str_repeat('fair ', 10) . 'notebok', [20], 0));
    }

    #[Test]
    public function wordsDisappearWhenTheirLastRecordHasExpired(): void
    {
        $this->buildVocabulary();

        self::assertSame('lantern', $this->createCorrector()->correct('lanterm', [20], 0));

        $afterLastEndtime = new Context();
        $afterLastEndtime->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@2000000060')));
        self::assertNull($this->createCorrector($afterLastEndtime)->correct('lanterm', [20], 0));
    }

    #[Test]
    public function resultListSuggestsTheCorrectedPhraseWhenNothingIsFound(): void
    {
        $this->buildVocabulary();
        $base = $this->writeSite(['kesearchExtended' => ['spelling' => ['enabled' => true]]]);

        $body = $this->search($base . 'search', 'Notebok');
        self::assertMatchesRegularExpression('#Did you mean <a href="[^"]*tx_kesearch_pi1%5Bsword%5D=Notebook[^"]*">Notebook</a>\?#', $body);

        $body = $this->search($base . 'de/suche', 'Notizbch');
        self::assertMatchesRegularExpression('#Meinten Sie <a href="/de/suche\?[^"]*sword%5D=Notizbuch[^"]*">Notizbuch</a>\?#', $body);

        self::assertStringNotContainsString('tx-ximatypo3kesearchextended-spelling', $this->search($base . 'search', 'Confidentail'));
        self::assertStringNotContainsString('tx-ximatypo3kesearchextended-spelling', $this->search($base . 'search', 'Notebook'));

        $body = $this->search($base . 'search', '<b>Notebok</b>');
        self::assertStringContainsString('&lt;b&gt;Notebook&lt;/b&gt;</a>', $body);
        self::assertStringNotContainsString('<b>Notebook', $body);
    }

    #[Test]
    public function resultListIsUnchangedWhileTheSettingIsOff(): void
    {
        $this->buildVocabulary();
        $base = $this->writeSite([]);

        self::assertStringNotContainsString('tx-ximatypo3kesearchextended-spelling', $this->search($base . 'search', 'Notebok'));
    }

    private function buildVocabulary(): string
    {
        $commandTester = new CommandTester($this->get(CommandRegistry::class)->get('kesearch-extended:vocabulary'));
        self::assertSame(0, $commandTester->execute([]));

        return $commandTester->getDisplay();
    }

    /**
     * @return array<string, array{records: int, endtime: int}>
     */
    private function vocabulary(): array
    {
        $rows = $this->getConnectionPool()->getConnectionForTable(Vocabulary::TABLE)->select(['pid', 'language', 'word', 'records', 'endtime'], Vocabulary::TABLE)->fetchAllAssociative();
        $words = [];
        foreach ($rows as $row) {
            $key = $row['pid'] . ':' . $row['language'] . ':' . $row['word'];
            self::assertArrayNotHasKey($key, $words, 'Duplicate ' . $key);
            $words[$key] = ['records' => (int)$row['records'], 'endtime' => (int)$row['endtime']];
        }

        return $words;
    }

    private function createCorrector(?Context $context = null): SpellingCorrector
    {
        return new SpellingCorrector($this->getConnectionPool(), $context ?? $this->get(Context::class), new Vocabulary($this->get(ExtensionConfiguration::class)));
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeSite(array $settings): string
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('spelling', [
            'base' => self::BASE,
            'rootPageId' => 1,
            'dependencies' => ['typo3/fluid-styled-content', 'tpwd/ke_search', 'xima/kesearch-extended'],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $siteWriter->writeSettings('spelling', $settings);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        file_put_contents(Environment::getConfigPath() . '/sites/spelling/setup.typoscript', "page = PAGE\npage.10 < styles.content.get\n");

        return self::BASE;
    }

    private function search(string $url, string $searchWord): string
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest($url))->withQueryParameter('tx_kesearch_pi1[sword]', $searchWord)
        );
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }
}
