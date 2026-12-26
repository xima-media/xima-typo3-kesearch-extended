<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Integration;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Yaml\Yaml;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use Tpwd\KeSearch\IndexerConfiguration\IndexerConfigurationNormalizer;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\ProbeIndexerConfigurationProvider;

/**
 * Indexes a website by its sitemap, answered by a fake HTTP handler, into the
 * storage folder 30 of the consuming site of
 * Tests/Functional/Fixtures/index-export.csv.
 */
final class SitemapSourceTest extends FunctionalTestCase
{
    use ExportSiteTrait;

    private const CONFIGURATION = <<<'YAML'
        identifier: docs
        title: 'Documentation'
        type: kesearch_extended_external
        storagepid: 30
        adapter: sitemap
        source_url: 'https://docs.example.org/sitemap.xml'
        content_selector: 'main'
        exclude_selector: 'nav, .cookie-banner'
        allowed_hosts: 'cdn.example.org'
        YAML;

    private const SITEMAP = 'https://docs.example.org/sitemap.xml';

    private const RECORD_TYPE = 'external_docs';

    private const TIMEOUT = 'timeout';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/external_source_probe',
    ];

    /**
     * @var array<string, array{int|string, string, array<string, string>}> status (or a timeout), body and headers by URL
     */
    private static array $responses = [];

    /**
     * @var list<string>
     */
    private static array $requestedUrls = [];

    /**
     * @var list<string> the Authorization and Cookie headers of every request
     */
    private static array $credentials = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index-export.csv');
        $this->writeConsumerSite();
        putenv(self::TOKEN_ENV . '=secret-token');
        self::$responses = [];
        self::$requestedUrls = [];
        self::$credentials = [];
        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['external_source_probe'] = static fn (callable $handler): callable => static function (RequestInterface $request, array $options): PromiseInterface {
            self::$requestedUrls[] = (string)$request->getUri();
            self::$credentials[] = $request->getHeaderLine('Authorization') . $request->getHeaderLine('Cookie');
            [$status, $body, $headers] = self::$responses[(string)$request->getUri()] ?? [404, '', []];
            if ($status === self::TIMEOUT) {
                return Create::rejectionFor(new ConnectException('Operation timed out', $request));
            }

            return Create::promiseFor(new Response((int)$status, $headers, $body));
        };
        $this->configure([]);
    }

    protected function tearDown(): void
    {
        putenv(self::TOKEN_ENV);
        ProbeIndexerConfigurationProvider::$configurations = [];
        unset($GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['external_source_probe']);
        parent::tearDown();
    }

    #[Test]
    public function pagesOfTheSitemapAreStored(): void
    {
        $this->configure(['token_env' => self::TOKEN_ENV]);
        self::$responses = [
            self::SITEMAP => self::urlSet(['https://docs.example.org/library/' => '2026-04-15T12:00:00+00:00', 'https://docs.example.org/de/bibliothek' => '']),
            'https://docs.example.org/library/' => self::page('Library', 'en', '<p>Opening <b>hours</b></p><p>of the reading room</p><nav>Menu</nav><div class="cookie-banner">Cookies</div><script>var tracking;</script>', '<meta name="description" content="Hours and rooms">'),
            'https://docs.example.org/de/bibliothek' => self::page('Bibliothek', 'de-DE', '<p>Öffnungszeiten</p>'),
        ];

        $report = $this->index();

        self::assertStringContainsString('Stored: 2, skipped: 0.', $report);
        $rows = $this->rows();
        self::assertSame(['Library', 'Bibliothek'], array_keys($rows));
        self::assertEquals([
            'pid' => 30,
            'targetpid' => 'https://docs.example.org/library/',
            'content' => 'Library Opening hours of the reading room',
            'abstract' => 'Hours and rooms',
            'language' => 0,
            'fe_group' => '',
            'sortdate' => 1776254400,
            'orig_uid' => (string)hexdec(substr(sha1('https://docs.example.org/library'), 0, 13)),
        ], array_intersect_key($rows['Library'], array_flip(['pid', 'targetpid', 'content', 'abstract', 'language', 'fe_group', 'sortdate', 'orig_uid'])));
        self::assertSame(1, (int)$rows['Bibliothek']['language']);
        self::assertSame('Bibliothek Öffnungszeiten', $rows['Bibliothek']['content']);
        self::assertSame(['', '', ''], self::$credentials);
    }

    #[Test]
    public function sitemapsOfASitemapIndexAreRead(): void
    {
        self::$responses = [
            self::SITEMAP => self::sitemapIndex(['https://docs.example.org/sitemap-pages.xml', 'https://cdn.example.org/sitemap-news.xml', 'https://other.example.net/sitemap.xml']),
            'https://docs.example.org/sitemap-pages.xml' => self::urlSet(['https://docs.example.org/a' => '']),
            'https://cdn.example.org/sitemap-news.xml' => self::urlSet(['https://cdn.example.org/b' => '']),
            'https://docs.example.org/a' => self::page('First'),
            'https://cdn.example.org/b' => self::page('Second'),
        ];

        $this->index();

        self::assertSame(['First', 'Second'], array_keys($this->rows()));
        self::assertNotContains('https://other.example.net/sitemap.xml', self::$requestedUrls);
    }

    #[Test]
    public function onlyUrlsOnAllowedHostsAreRequested(): void
    {
        self::$responses = [
            self::SITEMAP => self::urlSet([
                'https://docs.example.org/a' => '',
                'https://other.example.net/b' => '',
                'https://cdn.example.org/c' => '',
                'https://docs.example.org/redirect-away' => '',
                'https://docs.example.org/redirect-inside' => '',
                'http://docs.example.org/redirect-twice' => '',
                'https://user:secret@docs.example.org/credentials' => '',
                'https://docs.example.org/redirect-credentials' => '',
            ]),
            'https://docs.example.org/a' => self::page('On the sitemap host'),
            'https://other.example.net/b' => self::page('On another host'),
            'https://cdn.example.org/c' => self::page('On an allowed host'),
            'https://docs.example.org/redirect-away' => [301, '', ['Location' => 'https://other.example.net/moved']],
            'https://other.example.net/moved' => self::page('Moved to another host'),
            'https://docs.example.org/redirect-inside' => [302, '', ['Location' => '/moved#top']],
            'https://docs.example.org/moved' => self::page('Moved on the host'),
            'http://docs.example.org/redirect-twice' => [301, '', ['Location' => 'https://docs.example.org/redirect-twice']],
            'https://docs.example.org/redirect-twice' => [302, '', ['Location' => 'https://other.example.net/moved']],
            'https://user:secret@docs.example.org/credentials' => self::page('With credentials'),
            'https://docs.example.org/credentials' => self::page('With credentials'),
            'https://docs.example.org/redirect-credentials' => [302, '', ['Location' => 'https://user:secret@docs.example.org/credentials']],
        ];

        $this->index();

        $rows = $this->rows();
        self::assertSame(['On the sitemap host', 'On an allowed host', 'Moved on the host'], array_keys($rows));
        self::assertSame('https://docs.example.org/moved', $rows['Moved on the host']['targetpid']);
        foreach (self::$requestedUrls as $url) {
            self::assertContains(parse_url($url, PHP_URL_HOST), ['docs.example.org', 'cdn.example.org'], $url);
        }
        self::assertSame([''], array_unique(self::$credentials));
    }

    #[Test]
    public function pagesThatMustNotBeIndexedAreSkipped(): void
    {
        self::$responses = [
            self::SITEMAP => self::urlSet(array_fill_keys(array_map(static fn (string $path): string => 'https://docs.example.org/' . $path, [
                'valid', 'noindex', 'second-robots-tag', 'robots-none', 'header-noindex', 'pdf', 'canonical-elsewhere', 'canonical-itself', 'sub/canonical-by-base', 'canonical-elsewhere-by-base', 'gone', 'forbidden', 'no-language', 'no-main', 'too-large',
            ]), '')),
            'https://docs.example.org/valid' => self::page('Valid'),
            'https://docs.example.org/noindex' => self::page('Noindex', 'en', '<p>Text</p>', '<meta name="ROBOTS" content="noindex, follow">'),
            'https://docs.example.org/second-robots-tag' => self::page('Second robots tag', 'en', '<p>Text</p>', '<meta name="robots" content="index, follow"><meta name="robots" content="noindex">'),
            'https://docs.example.org/robots-none' => self::page('Robots none', 'en', '<p>Text</p>', '<meta name="robots" content="none">'),
            'https://docs.example.org/header-noindex' => [200, self::html('Header noindex'), ['Content-Type' => 'text/html', 'X-Robots-Tag' => 'noindex']],
            'https://docs.example.org/pdf' => [200, '%PDF-1.7', ['Content-Type' => 'application/pdf']],
            'https://docs.example.org/canonical-elsewhere' => self::page('Canonical elsewhere', 'en', '<p>Text</p>', '<link rel="canonical" href="/valid">'),
            'https://docs.example.org/canonical-itself' => self::page('Canonical itself', 'en', '<p>Text</p>', '<link rel="Canonical" href="https://DOCS.example.org/canonical-itself/">'),
            'https://docs.example.org/sub/canonical-by-base' => self::page('Canonical by base', 'en', '<p>Text</p>', '<base href="/"><link rel="canonical" href="sub/canonical-by-base">'),
            'https://docs.example.org/canonical-elsewhere-by-base' => self::page('Canonical elsewhere by base', 'en', '<p>Text</p>', '<base href="https://docs.example.org/sub/"><link rel="canonical" href="canonical-elsewhere-by-base">'),
            'https://docs.example.org/gone' => [410, '', []],
            'https://docs.example.org/forbidden' => [403, self::html('Forbidden'), ['Content-Type' => 'text/html']],
            'https://docs.example.org/no-language' => [200, '<html><head><title>No language</title></head><body><main>Text</main></body></html>', ['Content-Type' => 'text/html']],
            'https://docs.example.org/no-main' => [200, '<html lang="en"><head><title>No main</title></head><body><div>Text</div></body></html>', ['Content-Type' => 'text/html']],
            'https://docs.example.org/too-large' => self::page('Too large', 'en', str_repeat('<p>Text</p>', 300000)),
        ];

        $report = $this->index();

        self::assertSame(['Valid', 'Canonical itself', 'Canonical by base'], array_keys($this->rows()));
        self::assertStringContainsString('Stored: 3, skipped: 1.', $report);
    }

    #[Test]
    public function pageWithoutLanguageGetsAFixedLanguage(): void
    {
        $this->configure(['language' => 1]);
        self::$responses = [
            self::SITEMAP => self::urlSet(['https://docs.example.org/a' => '', 'https://docs.example.org/b' => '']),
            'https://docs.example.org/a' => [200, '<html><head><title>No language</title></head><body><main>Text</main></body></html>', ['Content-Type' => 'text/html']],
            'https://docs.example.org/b' => self::page('English'),
        ];

        $this->index();

        self::assertSame(['No language' => 1, 'English' => 1], array_map(static fn (array $row): int => (int)$row['language'], $this->rows()));
    }

    #[Test]
    public function pagesInAnotherCharsetAreConverted(): void
    {
        self::$responses = [
            self::SITEMAP => self::urlSet(['https://docs.example.org/a' => '']),
            'https://docs.example.org/a' => [200, (string)mb_convert_encoding(self::html('Café', 'fr', '<p>Crème brûlée</p>'), 'ISO-8859-1', 'UTF-8'), ['Content-Type' => 'text/html; charset=ISO-8859-1']],
        ];
        $this->configure(['language' => 0]);

        $this->index();

        self::assertSame('Café Crème brûlée', $this->rows()['Café']['content']);
    }

    #[Test]
    public function fullRunRemovesPagesThatLeftTheSitemap(): void
    {
        $this->indexPages(3);
        $uids = array_column($this->rows(), 'uid', 'title');

        $this->respondWithPages(2);
        $this->index();

        self::assertSame(['Page 1', 'Page 2'], array_keys($this->rows()));
        self::assertSame([$uids['Page 1'], $uids['Page 2']], array_column($this->rows(), 'uid'));
    }

    #[Test]
    public function pageThatFailsThisTimeKeepsItsRow(): void
    {
        $this->indexPages(20);

        $this->respondWithPages(10);
        self::$responses['https://docs.example.org/page-3'] = [503, '', []];
        $report = $this->index();

        self::assertSame(['Page 1', 'Page 2', 'Page 3', 'Page 4', 'Page 5', 'Page 6', 'Page 7', 'Page 8', 'Page 9', 'Page 10'], array_keys($this->rows()));
        self::assertStringContainsString('Stored: 9, skipped: 0. Failed: 1, of which kept from the last run: 1.', $report);
    }

    #[Test]
    public function failedPageWithoutRowDoesNotCountForMinRatio(): void
    {
        $this->indexPages(20);

        $this->respondWithPages(9);
        $urls = array_fill_keys(array_map(static fn (int $number): string => 'https://docs.example.org/page-' . $number, [1, 2, 3, 4, 5, 6, 7, 8, 9, 21]), '');
        self::$responses[self::SITEMAP] = self::urlSet($urls);
        self::$responses['https://docs.example.org/page-21'] = [503, '', []];
        $report = $this->index();

        self::assertCount(20, $this->rows());
        self::assertStringContainsString('Only 9 documents were stored, the index had 20.', $report);
    }

    /**
     * @return array<string, array{array<string, mixed>, \Closure(): void, string}>
     */
    public static function failingRuns(): array
    {
        return [
            'sitemap with HTTP 500' => [[], static function (): void {
                self::$responses[self::SITEMAP] = [500, '', []];
            }, 'The sitemap "' . self::SITEMAP . '" could not be read: HTTP 500'],
            'sitemap with HTTP 404' => [[], static function (): void {
                unset(self::$responses[self::SITEMAP]);
            }, 'could not be read: HTTP 404'],
            'sitemap timeout' => [[], static function (): void {
                self::$responses[self::SITEMAP] = [self::TIMEOUT, '', []];
            }, 'could not be read: Operation timed out'],
            'sitemap redirecting to another host' => [[], static function (): void {
                self::$responses[self::SITEMAP] = [301, '', ['Location' => 'https://other.example.net/sitemap.xml']];
                self::$responses['https://other.example.net/sitemap.xml'] = self::urlSet(['https://other.example.net/a' => '']);
            }, '"https://other.example.net/sitemap.xml" is not on an allowed host.'],
            'no XML' => [[], static function (): void {
                self::$responses[self::SITEMAP] = [200, '<html>', ['Content-Type' => 'text/html']];
            }, 'is no XML.'],
            'no sitemap' => [[], static function (): void {
                self::$responses[self::SITEMAP] = [200, '<feed/>', ['Content-Type' => 'application/xml']];
            }, '"' . self::SITEMAP . '" is no sitemap.'],
            'failing sitemap of the index' => [[], static function (): void {
                self::$responses[self::SITEMAP] = self::sitemapIndex(['https://docs.example.org/pages.xml', 'https://docs.example.org/news.xml']);
                self::$responses['https://docs.example.org/pages.xml'] = self::$responses['https://docs.example.org/sitemap-pages.xml'];
                self::$responses['https://docs.example.org/news.xml'] = [502, '', []];
            }, 'The sitemap "https://docs.example.org/news.xml" could not be read: HTTP 502'],
            'index inside the index' => [[], static function (): void {
                self::$responses[self::SITEMAP] = self::sitemapIndex(['https://docs.example.org/pages.xml']);
                self::$responses['https://docs.example.org/pages.xml'] = self::sitemapIndex(['https://docs.example.org/sitemap-pages.xml']);
            }, 'The sitemap "https://docs.example.org/pages.xml" of the sitemap index is no list of pages.'],
            'more pages than max_documents' => [['max_documents' => 2], static function (): void {
            }, 'The sitemap lists 3 pages, more than max_documents (2).'],
            'every page gone' => [[], static function (): void {
                foreach ([1, 2, 3] as $number) {
                    self::$responses['https://docs.example.org/page-' . $number] = [404, '', []];
                }
            }, 'No document was stored.'],
            'below min_ratio' => [[], static function (): void {
                self::$responses['https://docs.example.org/page-2'] = [404, '', []];
                self::$responses['https://docs.example.org/page-3'] = [404, '', []];
            }, 'Only 1 documents were stored, the index had 3.'],
            'more than 10 % of the pages failing' => [[], static function (): void {
                self::$responses['https://docs.example.org/page-2'] = [self::TIMEOUT, '', []];
            }, '1 of 3 documents failed.'],
            'unsupported selector' => [['content_selector' => 'main:first-child'], static function (): void {
            }, 'Option "content_selector" has the unsupported selector "main:first-child".'],
            'invalid allowed host' => [['allowed_hosts' => 'https://cdn.example.org/'], static function (): void {
            }, 'Option "allowed_hosts" has the invalid host "https://cdn.example.org/".'],
            'invalid max_documents' => [['max_documents' => 0], static function (): void {
            }, 'Option "max_documents" needs a number from 1.'],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param \Closure(): void $changeResponses
     */
    #[Test]
    #[DataProvider('failingRuns')]
    public function failingRunKeepsTheRows(array $options, \Closure $changeResponses, string $error): void
    {
        $this->indexPages(3);

        $this->configure($options);
        $this->respondWithPages(3);
        self::$responses['https://docs.example.org/sitemap-pages.xml'] = self::$responses[self::SITEMAP];
        $changeResponses();
        $report = $this->index();

        self::assertSame(['Page 1', 'Page 2', 'Page 3'], array_keys($this->rows()));
        self::assertStringContainsString(htmlspecialchars($error), $report);
        self::assertStringContainsString('The 3 rows of the source are kept.', $report);
        self::assertNotContains('https://other.example.net/sitemap.xml', self::$requestedUrls);
    }

    private function indexPages(int $count): void
    {
        $this->respondWithPages($count);
        self::assertStringContainsString(sprintf('Stored: %d, skipped: 0.', $count), $this->index());
        $this->makeRowsOlderThanTheNextRun();
    }

    private function respondWithPages(int $count): void
    {
        $urls = [];
        self::$responses = [];
        for ($number = 1; $number <= $count; $number++) {
            $url = 'https://docs.example.org/page-' . $number;
            $urls[$url] = '';
            self::$responses[$url] = self::page('Page ' . $number);
        }
        self::$responses[self::SITEMAP] = self::urlSet($urls);
    }

    /**
     * The cleanup of ke_search removes rows older than the start of the run,
     * and runs of a test start within the same second.
     */
    private function makeRowsOlderThanTheNextRun(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_kesearch_index')
            ->executeStatement('UPDATE tx_kesearch_index SET tstamp = tstamp - 60 WHERE tstamp > 60');
    }

    /**
     * The runner is a shared service that adds the additional fields again on
     * every run, which only one run per process tolerates.
     */
    private function index(): string
    {
        $indexerRunner = GeneralUtility::makeInstance(IndexerRunner::class);
        $indexerRunner->additionalFields = [];

        return (string)$indexerRunner->startIndexing(true);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function configure(array $options): void
    {
        $configuration = array_merge(Yaml::parse(self::CONFIGURATION), $options);
        ProbeIndexerConfigurationProvider::$configurations = [
            (array)GeneralUtility::makeInstance(IndexerConfigurationNormalizer::class)->normalize($configuration, 'EXT:external_source_probe/Configuration/KeSearch/IndexerConfigurations/docs.yaml'),
        ];
    }

    /**
     * @return array<string, array<string, mixed>> by title, in the order of the uid
     */
    private function rows(): array
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tx_kesearch_index');
        $rows = $queryBuilder
            ->select('*')
            ->from('tx_kesearch_index')
            ->where($queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter(self::RECORD_TYPE)))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_column($rows, null, 'title');
    }

    /**
     * @param array<string, string> $urls the lastmod of each URL
     * @return array{int, string, array<string, string>}
     */
    private static function urlSet(array $urls): array
    {
        $entries = '';
        foreach ($urls as $url => $lastModified) {
            $entries .= '<url><loc>' . htmlspecialchars($url) . '</loc>' . ($lastModified !== '' ? '<lastmod>' . $lastModified . '</lastmod>' : '') . '</url>';
        }

        return [200, '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $entries . '</urlset>', ['Content-Type' => 'application/xml']];
    }

    /**
     * @param list<string> $urls
     * @return array{int, string, array<string, string>}
     */
    private static function sitemapIndex(array $urls): array
    {
        $entries = '';
        foreach ($urls as $url) {
            $entries .= '<sitemap><loc>' . htmlspecialchars($url) . '</loc></sitemap>';
        }

        return [200, '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $entries . '</sitemapindex>', ['Content-Type' => 'application/xml']];
    }

    /**
     * @return array{int, string, array<string, string>}
     */
    private static function page(string $title, string $language = 'en', string $main = '<p>Text</p>', string $head = ''): array
    {
        return [200, self::html($title, $language, $main, $head), ['Content-Type' => 'text/html; charset=utf-8']];
    }

    private static function html(string $title, string $language = 'en', string $main = '<p>Text</p>', string $head = ''): string
    {
        return '<!DOCTYPE html><html lang="' . $language . '"><head><meta charset="utf-8"><title>' . $title . '</title>' . $head . '</head>'
            . '<body><header>Site header</header><main><h1>' . $title . '</h1>' . $main . '</main></body></html>';
    }
}
