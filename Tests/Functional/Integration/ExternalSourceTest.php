<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Integration;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Yaml\Yaml;
use Tpwd\KeSearch\Indexer\IndexerBase;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use Tpwd\KeSearch\IndexerConfiguration\IndexerConfigurationNormalizer;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Integration\Export\IndexExportMiddleware;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\ProbeIndexerConfigurationProvider;

/**
 * Indexes the export of another installation, answered by a fake HTTP
 * handler, into the storage folder 30 of the consuming site of
 * Tests/Functional/Fixtures/index-export.csv.
 */
final class ExternalSourceTest extends FunctionalTestCase
{
    use ExportSiteTrait;

    private const CONFIGURATION = <<<'YAML'
        identifier: partner
        title: 'Partner site'
        type: kesearch_extended_external
        storagepid: 30
        filteroption: 7
        adapter: typo3
        source_url: 'https://export.example.com/'
        token_env: KESEARCH_EXTENDED_TEST_EXPORT_TOKENS
        YAML;

    private const RECORD_TYPE = 'external_partner';

    private const DAY = 86400;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/external_source_probe',
    ];

    /**
     * @var array<string, array{int, string, array<string, string>}> status, body and headers by URL
     */
    private static array $responses = [];

    /**
     * @var list<RequestInterface>
     */
    private static array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index-export.csv');
        $this->writeConsumerSite();
        putenv(self::TOKEN_ENV . '=secret-token');
        self::$responses = [];
        self::$requests = [];
        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['external_source_probe'] = static fn (callable $handler): callable => static function (RequestInterface $request, array $options): PromiseInterface {
            self::$requests[] = $request;
            [$status, $body, $headers] = self::$responses[(string)$request->getUri()] ?? [404, '', []];

            return Create::promiseFor(new Response($status, $headers, $body));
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
    public function documentsOfTheSourceAreStored(): void
    {
        $this->respond([0 => self::exportPage([
            self::document('a', 'Library', 'en-US', ['content' => 'Opening hours', 'abstract' => 'Hours', 'sortdate' => 1776254400, 'starttime' => 1700000000, 'endtime' => 2000000000]),
            self::document('b', 'Bibliothek', 'de-DE'),
            self::document('c', 'Bibliothek Zürich', 'de-CH'),
            self::document('d', 'Every language', null),
        ])]);

        $report = $this->index();

        self::assertStringContainsString('Stored: 4, skipped: 0.', $report);
        self::assertEquals([
            'pid' => 30,
            'title' => 'Library',
            'targetpid' => 'https://export.example.com/a',
            'content' => 'Opening hours',
            'abstract' => 'Hours',
            'language' => 0,
            'tags' => '#partner#',
            'fe_group' => '',
            'sortdate' => 1776254400,
            'starttime' => 1700000000,
            'endtime' => 2000000000,
            'orig_uid' => (string)hexdec(substr(sha1('a'), 0, 13)),
        ], array_intersect_key($this->rows()['Library'], array_flip(['pid', 'title', 'targetpid', 'content', 'abstract', 'language', 'tags', 'fe_group', 'sortdate', 'starttime', 'endtime', 'orig_uid'])));
        self::assertSame(['Library' => 0, 'Bibliothek' => 1, 'Bibliothek Zürich' => 1, 'Every language' => -1], array_map(static fn (array $row): int => (int)$row['language'], $this->rows()));
        self::assertCount(1, self::$requests);
        self::assertSame('Bearer secret-token', self::$requests[0]->getHeaderLine('Authorization'));
    }

    #[Test]
    public function everyPageOfTheExportIsRead(): void
    {
        $this->respond([
            0 => self::exportPage([self::document('a', 'First'), self::document('b', 'Second')], 3, 12),
            12 => self::exportPage([self::document('c', 'Third')], 3),
        ]);

        $this->index();

        self::assertSame(['First', 'Second', 'Third'], array_keys($this->rows()));
        self::assertCount(2, self::$requests);
    }

    #[Test]
    public function fullRunRemovesDocumentsThatDisappeared(): void
    {
        $this->respond([0 => self::exportPage([self::document('a', 'First'), self::document('b', 'Second'), self::document('c', 'Third')])]);
        $this->index();
        $uids = array_column($this->rows(), 'uid', 'title');
        $this->makeRowsOlderThanTheNextRun();
        $this->respond([0 => self::exportPage([self::document('a', 'First'), self::document('c', 'Third changed')])]);
        $this->index();

        self::assertSame(['First', 'Third changed'], array_keys($this->rows()));
        self::assertSame([$uids['First'], $uids['Third']], array_column($this->rows(), 'uid'));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<int, array{int, string, array<string, string>}>, string}>
     */
    public static function failingRuns(): array
    {
        $twoDocuments = [self::document('a', 'First'), self::document('b', 'Second')];

        return [
            'HTTP 401' => [[], [0 => [401, '', []]], 'The page of the export after 0 answered with HTTP 401.'],
            'HTTP 403' => [[], [0 => [403, '', []]], 'The page of the export after 0 answered with HTTP 403.'],
            'HTTP 500' => [[], [0 => [500, '', []]], 'The page of the export after 0 answered with HTTP 500.'],
            'redirect' => [[], [0 => [302, '', ['Location' => 'https://elsewhere.example.com/']]], 'The page of the export after 0 answered with HTTP 302.'],
            'no JSON' => [[], [0 => [200, '<html></html>', []]], 'The page of the export after 0 is no export page.'],
            'failing second page' => [[], [0 => self::exportPage($twoDocuments, 4, 12), 12 => [500, '', []]], 'The page of the export after 12 answered with HTTP 500.'],
            'repeated page' => [[], [0 => self::exportPage($twoDocuments, 4, 12), 12 => self::exportPage($twoDocuments, 4, 12)], 'The page of the export after 12 does not continue it.'],
            'changed revision' => [[], [0 => self::exportPage($twoDocuments, 3, 12), 12 => self::exportPage([self::document('c', 'Third')], 3, null, 'r2')], 'The export changed while it was read.'],
            'repeated document' => [[], [0 => self::exportPage($twoDocuments, 4, 12), 12 => self::exportPage([self::document('c', 'Third'), self::document('a', 'First')], 4)], 'The export sent document "a" twice.'],
            'more documents than announced' => [[], [0 => self::exportPage($twoDocuments, 3, 12), 12 => self::exportPage($twoDocuments, 3)], 'The export sent more than the announced 3 documents.'],
            'mistyped end time' => [[], [0 => self::exportPage([self::document('a', 'First', 'en-US', ['endtime' => '2000000000'])])], 'The export contains a document with missing or invalid fields.'],
            'missing locale' => [[], [0 => self::exportPage([array_diff_key(self::document('a', 'First'), ['locale' => true])])], 'The export contains a document with missing or invalid fields.'],
            'fewer documents than announced' => [[], [0 => self::exportPage($twoDocuments, 4)], 'The export announced 4 documents, but sent 2.'],
            'no documents' => [[], [0 => self::exportPage([], 0)], 'No document was stored.'],
            'below min_ratio' => [[], [0 => self::exportPage([self::document('a', 'First')])], 'Only 1 documents were stored, the index had 3.'],
            'below configured min_ratio' => [['min_ratio' => 0.9], [0 => self::exportPage($twoDocuments)], 'Only 2 documents were stored, the index had 3.'],
            'missing token' => [['token_env' => 'KESEARCH_EXTENDED_TEST_UNSET'], [], 'The environment variable "KESEARCH_EXTENDED_TEST_UNSET" is empty.'],
            'unknown adapter' => [['adapter' => 'unknown'], [], 'Unknown adapter "unknown".'],
            'source without TLS' => [['source_url' => 'http://export.example.com/'], [], 'Option "source_url" needs an https URL'],
            'invalid min_ratio' => [['min_ratio' => 2], [], 'Option "min_ratio" needs a number from 0 to 1.'],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param array<int, array{int, string, array<string, string>}> $responses
     */
    #[Test]
    #[DataProvider('failingRuns')]
    public function failingRunKeepsTheRows(array $options, array $responses, string $error): void
    {
        $this->indexThreeDocuments();

        $this->configure($options);
        $this->respond($responses);
        $report = $this->index();

        self::assertSame(['First', 'Second', 'Third'], array_keys($this->rows()));
        self::assertStringContainsString(htmlspecialchars($error), $report);
        self::assertStringContainsString('The 3 rows of the source are kept.', $report);
        foreach (self::$requests as $request) {
            self::assertSame('export.example.com', $request->getUri()->getHost());
        }
    }

    /**
     * @return array<string, array{int, array<string, mixed>, bool}>
     */
    public static function failingRunsAfterDays(): array
    {
        return [
            'within the default of 7 days' => [6, [], true],
            'after the default of 7 days' => [8, [], false],
            'after 1 configured day' => [2, ['max_stale_days' => 1], false],
            'within 30 configured days' => [20, ['max_stale_days' => 30], true],
            'with an invalid configuration' => [8, ['adapter' => 'unknown'], false],
            'with 0 configured days' => [0, ['max_stale_days' => 0], false],
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('failingRunsAfterDays')]
    public function rowsOfAFailingSourceGoAfterMaxStaleDays(int $daysSinceCompleteRun, array $options, bool $kept): void
    {
        $this->indexThreeDocuments();
        $this->get(Registry::class)->set('tx_ximatypo3kesearchextended', 'lastCompleteRun.' . self::RECORD_TYPE, time() - $daysSinceCompleteRun * self::DAY);

        $this->configure($options);
        $this->respond([0 => self::exportPage([self::document('a', 'First'), self::document('d', 'Fourth')], 4, 12), 12 => [500, '', []]]);
        $report = $this->index();

        self::assertSame($kept ? ['First', 'Second', 'Third', 'Fourth'] : [], array_keys($this->rows()));
        self::assertStringContainsString($kept ? 'rows of the source are kept.' : 'rows of the source are removed, its last complete run is more than', $report);
    }

    #[Test]
    public function completeRunRestartsTheStaleDays(): void
    {
        $this->get(Registry::class)->set('tx_ximatypo3kesearchextended', 'lastCompleteRun.' . self::RECORD_TYPE, time() - 30 * self::DAY);
        $this->indexThreeDocuments();

        $this->respond([0 => [500, '', []]]);
        $this->index();

        self::assertCount(3, $this->rows());
    }

    #[Test]
    public function firstFailureWithoutCompleteRunStartsTheStaleDays(): void
    {
        $this->indexThreeDocuments();
        $this->get(Registry::class)->remove('tx_ximatypo3kesearchextended', 'lastCompleteRun.' . self::RECORD_TYPE);

        $this->respond([0 => [500, '', []]]);
        $this->index();

        self::assertCount(3, $this->rows());
        self::assertEqualsWithDelta(time(), $this->get(Registry::class)->get('tx_ximatypo3kesearchextended', 'lastCompleteRun.' . self::RECORD_TYPE), 5);
    }

    #[Test]
    public function incrementalRunSkipsTheSource(): void
    {
        $this->indexThreeDocuments();
        self::$requests = [];

        $this->respond([0 => [500, '', []]]);
        $report = $this->index(IndexerBase::INDEXING_MODE_INCREMENTAL);

        self::assertStringContainsString('Skipped: external sources are only indexed in full runs.', $report);
        self::assertSame([], self::$requests);
        self::assertCount(3, $this->rows());
    }

    #[Test]
    public function invalidDocumentsAreSkipped(): void
    {
        $this->respond([0 => self::exportPage([
            self::document('a', 'Valid'),
            self::document('b', 'Script link', 'en-US', ['url' => 'javascript:alert(1)']),
            self::document('c', 'Relative link', 'en-US', ['url' => '/relative']),
            self::document('d', ''),
            self::document('e', 'Unknown language', 'fr-FR'),
            self::document('', 'Without id'),
        ])]);

        $report = $this->index();

        self::assertSame(['Valid'], array_keys($this->rows()));
        self::assertStringContainsString('Stored: 1, skipped: 5.', $report);
    }

    #[Test]
    public function fixedLanguageAppliesToEveryDocumentOfALanguage(): void
    {
        $this->configure(['language' => 1]);
        $this->respond([0 => self::exportPage([self::document('a', 'English', 'en-US'), self::document('b', 'French', 'fr-FR'), self::document('c', 'Every language', null)])]);

        $this->index();

        self::assertSame(['English' => 1, 'French' => 1, 'Every language' => -1], array_map(static fn (array $row): int => (int)$row['language'], $this->rows()));
    }

    #[Test]
    public function exportedRecordsArriveWithoutProtectedContent(): void
    {
        $this->writeExportSite(['enabled' => true, 'tokenEnv' => self::TOKEN_ENV, 'startingPoints' => '20']);
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::EXPORT_BASE))
                ->withQueryParameter(IndexExportMiddleware::PARAMETER . '[after]', '0')
                ->withHeader('Authorization', 'Bearer secret-token')
        );
        self::assertSame(200, $response->getStatusCode());
        $this->respond([0 => [200, (string)$response->getBody(), []]]);

        $report = $this->index();

        self::assertStringContainsString('Stored: 5, skipped: 0.', $report);
        $rows = $this->rows();
        self::assertSame(['Public page', 'Öffentliche Seite', 'Zero group page', 'Every language', 'Content element'], array_keys($rows));
        self::assertSame(['https://export.example.com/about', 'https://export.example.com/de/ueber-uns'], [$rows['Public page']['targetpid'], $rows['Öffentliche Seite']['targetpid']]);
        self::assertSame([0, 1, 0, -1, 0], array_map(static fn (array $row): int => (int)$row['language'], array_values($rows)));
        foreach ($rows as $row) {
            self::assertSame('', $row['fe_group']);
            self::assertStringNotContainsString('secret hidden words', (string)$row['hidden_content']);
        }
    }

    private function indexThreeDocuments(): void
    {
        $this->respond([0 => self::exportPage([self::document('a', 'First'), self::document('b', 'Second'), self::document('c', 'Third')])]);
        self::assertStringContainsString('Stored: 3, skipped: 0.', $this->index());
        $this->makeRowsOlderThanTheNextRun();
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
    private function index(int $indexingMode = IndexerBase::INDEXING_MODE_FULL): string
    {
        $indexerRunner = GeneralUtility::makeInstance(IndexerRunner::class);
        $indexerRunner->additionalFields = [];

        return (string)$indexerRunner->startIndexing(true, [], '', $indexingMode);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function configure(array $options): void
    {
        $configuration = array_merge(Yaml::parse(self::CONFIGURATION), $options);
        ProbeIndexerConfigurationProvider::$configurations = [
            (array)GeneralUtility::makeInstance(IndexerConfigurationNormalizer::class)->normalize($configuration, 'EXT:external_source_probe/Configuration/KeSearch/IndexerConfigurations/partner.yaml'),
        ];
    }

    /**
     * @param array<int, array{int, string, array<string, string>}> $responses the responses by the value of after
     */
    private function respond(array $responses): void
    {
        self::$responses = [];
        foreach ($responses as $after => $response) {
            self::$responses[self::EXPORT_BASE . '?' . http_build_query([IndexExportMiddleware::PARAMETER => ['after' => $after]])] = $response;
        }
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
     * @param list<array<string, mixed>> $documents
     * @return array{int, string, array<string, string>}
     */
    private static function exportPage(array $documents, ?int $total = null, ?int $next = null, string $revision = 'r1'): array
    {
        $total ??= count($documents);

        return [200, json_encode(['total' => $total, 'revision' => $revision, 'documents' => $documents, 'next' => $next], JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json']];
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function document(string $id, string $title, ?string $locale = 'en-US', array $fields = []): array
    {
        return array_merge([
            'id' => $id,
            'url' => 'https://export.example.com/' . $id,
            'title' => $title,
            'content' => 'Content of ' . $title,
            'abstract' => '',
            'locale' => $locale,
            'sortdate' => 0,
            'starttime' => 0,
            'endtime' => 0,
        ], $fields);
    }
}
