<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Backend;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Backend\ZeroResults\ZeroResultsController;
use Xima\XimaTypo3KesearchExtended\Statistics\ZeroResultPhraseRepository;

final class ZeroResultsModuleTest extends FunctionalTestCase
{
    private const DAY = 86400;
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const MEMBER_SEARCH_PAGE = 3;
    private const KEYWORD_PAGE = 4;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    private mixed $previousRequest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousRequest = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/zero-results.csv');
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('zero', [
            'base' => 'https://zero.example.com/',
            'rootPageId' => 1,
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        foreach ([1, 4, 9] as $days) {
            $this->search('tablet stand', 2, time() - $days * self::DAY);
            $this->search('members only', self::MEMBER_SEARCH_PAGE, time() - $days * self::DAY);
        }
    }

    protected function tearDown(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = $this->previousRequest;
        parent::tearDown();
    }

    #[Test]
    public function listsThePhrasesTheEditorMaySeeWithTheirActions(): void
    {
        $body = (string)$this->index(self::EDITOR, ['id' => self::KEYWORD_PAGE])->getBody();

        self::assertStringContainsString('tablet stand', $body);
        self::assertStringNotContainsString('members only', $body);
        self::assertStringContainsString('Create synonym group', $body);
        self::assertStringContainsString('Dismiss', $body);
        self::assertStringContainsString('Deutsch', $body);
        self::assertStringContainsString('members only', (string)$this->index(self::ADMIN, ['id' => self::KEYWORD_PAGE])->getBody());
    }

    #[Test]
    public function asksForAPageTheEditorCanOpen(): void
    {
        $body = (string)$this->index(self::EDITOR, ['id' => self::MEMBER_SEARCH_PAGE])->getBody();

        self::assertStringContainsString('Select a page of a site in the page tree.', $body);
        self::assertStringNotContainsString('tablet stand', $body);
    }

    #[Test]
    public function dismissesAPhraseAndReturnsToTheList(): void
    {
        $response = $this->dismiss(self::EDITOR, ['id' => (string)self::KEYWORD_PAGE, 'language' => '0', 'startingPoint' => '20', 'phrase' => 'tablet stand']);

        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('id=' . self::KEYWORD_PAGE, $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('tablet stand', (string)$this->index(self::EDITOR, ['id' => self::KEYWORD_PAGE])->getBody());
    }

    #[Test]
    public function ignoresDismissalsForLanguagesOutsideTheSiteAndMalformedFields(): void
    {
        foreach ([1, 4, 9] as $days) {
            $this->search('tablet stand', 2, time() - $days * self::DAY, 7);
        }

        $this->dismiss(self::ADMIN, ['id' => (string)self::KEYWORD_PAGE, 'language' => '7', 'startingPoint' => '20', 'phrase' => 'tablet stand']);
        $this->dismiss(self::ADMIN, ['id' => (string)self::KEYWORD_PAGE, 'language' => '0', 'startingPoint' => '20', 'phrase' => ['tablet stand']]);

        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable(ZeroResultPhraseRepository::DISMISSED_TABLE)->count('*', ZeroResultPhraseRepository::DISMISSED_TABLE, []));
    }

    /**
     * @param array<string, int> $queryParams
     */
    private function index(int $userId, array $queryParams): ResponseInterface
    {
        return $this->get(ZeroResultsController::class)->indexAction($this->createRequest($userId)->withQueryParams($queryParams));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function dismiss(int $userId, array $body): ResponseInterface
    {
        return $this->get(ZeroResultsController::class)->dismissAction($this->createRequest($userId, '.dismiss')->withMethod('POST')->withParsedBody($body));
    }

    private function createRequest(int $userId, string $routeSuffix = ''): ServerRequest
    {
        $user = $this->setUpBackendUser($userId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $request = (new ServerRequest('https://zero.example.com/typo3/module/web/kesearch-extended/zero-results'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $this->get(Router::class)->getRoute(ZeroResultsController::MODULE . $routeSuffix))
            ->withAttribute('module', $this->get(ModuleProvider::class)->getModule(ZeroResultsController::MODULE, $user));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }

    private function search(string $phrase, int $page, int $tstamp, int $language = 0): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_search')->insert('tx_kesearch_stat_search', [
            'pid' => 20,
            'searchphrase' => $phrase,
            'tstamp' => $tstamp,
            'hits' => 0,
            'language' => $language,
        ]);
        foreach (explode(' ', $phrase) as $word) {
            $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_word')->insert('tx_kesearch_stat_word', [
                'pid' => 20,
                'word' => $word,
                'tstamp' => $tstamp,
                'pageid' => $page,
                'resultsfound' => 0,
                'language' => $language,
            ]);
        }
    }
}
