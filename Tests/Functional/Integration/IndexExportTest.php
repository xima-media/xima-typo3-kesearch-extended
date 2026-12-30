<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Integration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Integration\Export\IndexExport;
use Xima\XimaTypo3KesearchExtended\Integration\Export\IndexExportMiddleware;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion\RestrictedContentTrait;

/**
 * Requests the index export of the site with the index records of
 * Tests/Functional/Fixtures/index-export.csv.
 */
final class IndexExportTest extends FunctionalTestCase
{
    use ExportSiteTrait;
    use RestrictedContentTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index-export.csv');
        $this->writeExportSite(['enabled' => true, 'tokenEnv' => self::TOKEN_ENV, 'startingPoints' => '20,51']);
        putenv(self::TOKEN_ENV . '=first-token, second-token');
    }

    protected function tearDown(): void
    {
        putenv(self::TOKEN_ENV);
        parent::tearDown();
    }

    #[Test]
    public function exportsOnlyWhatAnAnonymousVisitorFinds(): void
    {
        $titles = array_column($this->export()['documents'], 'title');

        self::assertSame(['Public page', 'Öffentliche Seite', 'Zero group page', 'Every language', 'Content element'], $titles);
    }

    #[Test]
    public function pagesOfFoldersWithRestrictedContentAreNotExported(): void
    {
        $this->includeRestrictedContent();
        $response = $this->export();

        self::assertSame(['Content element'], array_column($response['documents'], 'title'));
        self::assertSame([1, null], [$response['total'], $response['next']]);

        $this->excludeRestrictedContentAgain(1);
        $response = $this->export();

        self::assertSame(['Public page', 'Content element'], array_column($response['documents'], 'title'));
        self::assertSame(2, $response['total']);
    }

    #[Test]
    public function userGroupsOfTheRequestDoNotCount(): void
    {
        $response = $this->export(0, 'first-token', (new InternalRequestContext())->withFrontendUserId(1));

        self::assertNotContains('Members page', array_column($response['documents'], 'title'));
    }

    #[Test]
    public function documentsHaveOnlyTheDocumentedFields(): void
    {
        $response = $this->export();

        self::assertSame(['total', 'revision', 'documents', 'next'], array_keys($response));
        self::assertSame([5, null], [$response['total'], $response['next']]);
        self::assertSame([
            'id' => 'page:20:4:0:4:::0',
            'url' => self::EXPORT_BASE . 'about',
            'title' => 'Public page',
            'content' => 'Opening hours of the library',
            'abstract' => 'Opening hours',
            'locale' => 'en-US',
            'sortdate' => 1776254400,
            'starttime' => 0,
            'endtime' => 0,
        ], $response['documents'][0]);
        self::assertStringNotContainsString('secret hidden words', json_encode($response, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function documentsLinkToTheirLanguage(): void
    {
        $documents = array_column($this->export()['documents'], null, 'title');

        self::assertSame('de-DE', $documents['Öffentliche Seite']['locale']);
        self::assertSame(self::EXPORT_BASE . 'de/ueber-uns', $documents['Öffentliche Seite']['url']);
        self::assertNull($documents['Every language']['locale']);
        self::assertSame(self::EXPORT_BASE . 'about#c12', $documents['Content element']['url']);
    }

    #[Test]
    public function pagesContinueAfterTheLastRecord(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tx_kesearch_index');
        for ($number = 1; $number <= IndexExport::DOCUMENTS_PER_PAGE; $number++) {
            $connection->insert('tx_kesearch_index', ['pid' => 20, 'title' => 'Paged ' . $number, 'type' => 'page', 'targetpid' => '4', 'orig_uid' => (string)(1000 + $number), 'fe_group' => '']);
        }

        $firstPage = $this->export();
        $connection->delete('tx_kesearch_index', ['uid' => 1]);
        $connection->delete('tx_kesearch_index', ['uid' => 2]);
        $secondPage = $this->export($firstPage['next']);
        $ids = [...array_column($firstPage['documents'], 'id'), ...array_column($secondPage['documents'], 'id')];

        self::assertSame(55, $firstPage['total']);
        self::assertCount(IndexExport::DOCUMENTS_PER_PAGE, $firstPage['documents']);
        self::assertIsInt($firstPage['next']);
        self::assertSame([53, null], [$secondPage['total'], $secondPage['next']]);
        self::assertCount(5, $secondPage['documents']);
        self::assertCount(55, array_unique($ids));
    }

    #[Test]
    public function revisionChangesWhileTheSiteIsIndexed(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tx_kesearch_index');
        $connection->update('tx_kesearch_index', ['tstamp' => 1800000000], ['uid' => 2]);
        $revisions = [$this->export()['revision']];
        $connection->update('tx_kesearch_index', ['fe_group' => '1', 'tstamp' => 1800000000], ['uid' => 1]);
        $revisions[] = $this->export()['revision'];
        $connection->delete('tx_kesearch_index', ['uid' => 4]);
        $revisions[] = $this->export()['revision'];

        self::assertSame($revisions, array_unique($revisions));
        self::assertSame($revisions[2], $this->export()['revision']);
    }

    #[Test]
    public function recordIndexedInTwoFoldersHasTwoIds(): void
    {
        $this->writeExportSite(['enabled' => true, 'tokenEnv' => self::TOKEN_ENV, 'startingPoints' => '20,21']);
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_kesearch_index')
            ->insert('tx_kesearch_index', ['pid' => 21, 'title' => 'Public page', 'type' => 'page', 'targetpid' => '4', 'orig_uid' => '4', 'fe_group' => '']);

        $ids = array_column(array_filter($this->export()['documents'], static fn (array $document): bool => $document['title'] === 'Public page'), 'id');

        self::assertCount(2, array_unique($ids));
    }

    #[Test]
    public function everyTokenOfTheVariableIsAccepted(): void
    {
        self::assertSame($this->export(0, 'first-token'), $this->export(0, 'second-token'));
    }

    #[Test]
    public function requestsWithoutValidTokenAreRejected(): void
    {
        foreach ([null, 'wrong-token', 'first-token, second-token', ''] as $token) {
            $response = $this->executeFrontendSubRequest($this->exportRequest(0, $token));

            self::assertSame(401, $response->getStatusCode(), (string)$token);
            self::assertSame('Bearer', $response->getHeaderLine('WWW-Authenticate'));
            self::assertSame(['error' => 'A valid bearer token is required.'], json_decode((string)$response->getBody(), true));
        }

        putenv(self::TOKEN_ENV . '=');
        self::assertSame(401, $this->executeFrontendSubRequest($this->exportRequest(0, 'first-token'))->getStatusCode());
        $this->writeExportSite(['enabled' => true, 'startingPoints' => '20']);
        self::assertSame(401, $this->executeFrontendSubRequest($this->exportRequest(0, 'first-token'))->getStatusCode());
    }

    #[Test]
    public function withoutStartingPointsNothingIsExported(): void
    {
        $this->writeExportSite(['enabled' => true, 'tokenEnv' => self::TOKEN_ENV, 'startingPoints' => '51']);

        self::assertSame(['total' => 0, 'revision' => '', 'documents' => [], 'next' => null], $this->export());
    }

    #[Test]
    public function disabledExportRendersThePage(): void
    {
        $this->writeExportSite(['enabled' => false, 'tokenEnv' => self::TOKEN_ENV, 'startingPoints' => '20']);

        $response = $this->executeFrontendSubRequest($this->exportRequest(0, 'first-token'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<html', (string)$response->getBody());
    }

    #[Test]
    public function postRequestRendersThePage(): void
    {
        $response = $this->executeFrontendSubRequest($this->exportRequest(0, 'first-token')->withMethod('POST'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<html', (string)$response->getBody());
    }

    /**
     * @return array<string, mixed>
     */
    private function export(int $after = 0, string $token = 'first-token', ?InternalRequestContext $context = null): array
    {
        $response = $this->executeFrontendSubRequest($this->exportRequest($after, $token), $context);

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    private function exportRequest(int $after, ?string $token): InternalRequest
    {
        $request = (new InternalRequest(self::EXPORT_BASE))->withQueryParameter(IndexExportMiddleware::PARAMETER . '[after]', (string)$after);

        return $token === null ? $request : $request->withHeader('Authorization', 'Bearer ' . $token);
    }
}
