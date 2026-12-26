<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Backend;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Backend\ZeroResults\KeywordPrefill;
use Xima\XimaTypo3KesearchExtended\Backend\ZeroResults\ReportRow;
use Xima\XimaTypo3KesearchExtended\Backend\ZeroResults\ZeroResultReport;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Statistics\ZeroResultPhraseRepository;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;

final class ZeroResultReportTest extends FunctionalTestCase
{
    private const DAY = 86400;
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const RESTRICTED_EDITOR = 3;
    private const STORAGE = 20;
    private const READ_ONLY_STORAGE = 21;
    private const OTHER_STORAGE = 60;
    private const SEARCH_PAGE = 2;
    private const MEMBER_SEARCH_PAGE = 3;
    private const KEYWORD_PAGE = 4;
    private const READ_ONLY_PAGE = 5;
    private const RETURN_URL = '/typo3/module/web/kesearch-extended/zero-results';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/zero-results.csv');
        $this->writeSite('zero', 1, [FeatureSettings::BOOST_KEYWORDS => true]);
        $this->writeSite('other', 50, []);
    }

    #[Test]
    public function listsPhrasesSearchedWithoutResultsOnSeveralDays(): void
    {
        $this->searchOnDays('tablet stand', [1, 2, 9]);
        $this->searchOnDays('notebook', [1, 2, 9], hits: 4);
        $this->searchOnDays('single day', [1, 1]);

        $rows = $this->report(self::ADMIN);

        self::assertSame(['tablet stand'], $this->phrases($rows));
        self::assertSame(3, $rows[0]->searches);
        self::assertSame(3, $rows[0]->days);
        self::assertSame(self::STORAGE, $rows[0]->startingPoint);
    }

    #[Test]
    public function countsOnlyTheSearchesWithoutResults(): void
    {
        $now = time();
        $this->search('tablet stand', $now - self::DAY);
        $this->search('tablet stand', $now - self::DAY, hits: 2);
        $this->searchOnDays('tablet stand', [9]);

        $rows = $this->report(self::ADMIN);

        self::assertSame(['tablet stand'], $this->phrases($rows));
        self::assertSame(2, $rows[0]->searches);
    }

    #[Test]
    public function neverListsAPhraseOfASingleVisitAroundMidnight(): void
    {
        $midnight = intdiv(time(), self::DAY) * self::DAY - 3 * self::DAY;
        $this->search('late visit', $midnight - 1800);
        $this->search('late visit', $midnight + 1800);

        self::assertSame([], $this->phrases($this->report(self::ADMIN)));
    }

    #[Test]
    public function usesTheMinimumDaysOfTheFrequentPhrases(): void
    {
        $this->writeSite('zero', 1, [FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => 4]);
        $this->searchOnDays('tablet stand', [1, 2, 9]);
        $this->searchOnDays('docking station', [1, 2, 3, 9]);

        self::assertSame(['docking station'], $this->phrases($this->report(self::ADMIN)));
    }

    #[Test]
    public function listsPhrasesOfTheLanguageAndSite(): void
    {
        $this->searchOnDays('tablet stand', [1, 9]);
        $this->searchOnDays('tablet ständer', [1, 9], language: 1);
        $this->searchOnDays('other site', [1, 9], startingPoint: self::OTHER_STORAGE, page: 51);
        $this->searchOnDays('plugin of the other site', [1, 9], page: 51);

        self::assertSame(['tablet stand'], $this->phrases($this->report(self::ADMIN)));
        self::assertSame(['tablet ständer'], $this->phrases($this->report(self::ADMIN, 1)));
        self::assertSame(['other site'], $this->phrases($this->report(self::ADMIN, 0, 50)));
    }

    #[Test]
    public function hidesSearchesOfPagesTheEditorCannotRead(): void
    {
        $this->searchOnDays('members only', [1, 9], page: self::MEMBER_SEARCH_PAGE);
        $this->searchOnDays('everywhere', [1, 9]);
        $this->searchOnDays('everywhere', [2, 3], page: self::MEMBER_SEARCH_PAGE);
        $this->searchOnDays('without words', [1, 9], page: null);
        $now = time();
        foreach ([1, 9] as $days) {
            $this->search('same second', $now - $days * self::DAY + 7);
            $this->search('same second', $now - $days * self::DAY + 7, page: self::MEMBER_SEARCH_PAGE);
        }

        self::assertSame(['everywhere', 'members only', 'same second'], $this->phrases($this->report(self::ADMIN)));
        $rows = $this->report(self::EDITOR);
        self::assertSame(['everywhere'], $this->phrases($rows));
        self::assertSame(2, $rows[0]->searches);
    }

    #[Test]
    public function hidesPhrasesOfStartingPointsAndLanguagesTheEditorCannotRead(): void
    {
        $this->searchOnDays('tablet stand', [1, 9]);
        $this->searchOnDays('tablet ständer', [1, 9], language: 1);
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['perms_group' => 0], ['uid' => self::STORAGE]);

        self::assertSame([], $this->report(self::EDITOR));
        self::assertSame([], $this->report(self::RESTRICTED_EDITOR, 1));
    }

    #[Test]
    public function offersToCreateAPrefilledSynonymGroupOnTheStartingPoint(): void
    {
        $this->searchOnDays('tablet ständer', [1, 9], language: 1);

        $url = $this->firstRow(self::EDITOR, 1)->synonymUrl;

        self::assertIsString($url);
        self::assertSame(
            [
                'edit' => [SynonymRepository::TABLE => [self::STORAGE => 'new']],
                'defVals' => [SynonymRepository::TABLE => ['terms' => 'tablet ständer', 'sys_language_uid' => '1']],
                'returnUrl' => self::RETURN_URL,
            ],
            $this->queryOf($url, ['edit', 'defVals', 'returnUrl'])
        );
    }

    #[Test]
    public function offersSynonymGroupsOnlyIfTheEditorMayCreateThem(): void
    {
        $this->searchOnDays('tablet stand', [1, 9]);
        $this->searchOnDays('read only', [1, 9], startingPoint: self::READ_ONLY_STORAGE);

        $rows = $this->report(self::EDITOR);
        self::assertSame(['read only', 'tablet stand'], $this->phrases($rows));
        self::assertSame([false, true], array_map(static fn (ReportRow $row): bool => $row->synonymUrl !== null, $this->sortByPhrase($rows)));
        self::assertNull($this->firstRow(self::RESTRICTED_EDITOR)->synonymUrl);

        $this->writeSite('zero', 1, [FeatureSettings::SYNONYMS => false]);
        self::assertNull($this->firstRow(self::ADMIN)->synonymUrl);
    }

    #[Test]
    public function offersToAddTheKeywordInTheFormOfTheSelectedPageOrItsTranslation(): void
    {
        $this->searchOnDays('tablet stand', [1, 9]);
        $this->searchOnDays('tablet ständer', [1, 9], language: 1);

        foreach ([0 => self::KEYWORD_PAGE, 1 => 104] as $languageId => $recordUid) {
            $url = $this->firstRow(self::EDITOR, $languageId)->keywordUrl;
            self::assertIsString($url);
            self::assertSame(
                [
                    'edit' => ['pages' => [$recordUid => 'edit']],
                    'columnsOnly' => ['pages' => ['keywords']],
                    KeywordPrefill::PARAMETER => $languageId === 0 ? 'tablet stand' : 'tablet ständer',
                ],
                $this->queryOf($url, ['edit', 'columnsOnly', KeywordPrefill::PARAMETER])
            );
        }
    }

    #[Test]
    public function offersKeywordsOnlyForEditablePagesWithTheKeywordsOn(): void
    {
        $this->searchOnDays('tablet stand', [1, 9]);

        self::assertNull($this->firstRow(self::EDITOR, 0, self::STORAGE)->keywordUrl);
        self::assertNull($this->firstRow(self::EDITOR, 0, self::READ_ONLY_PAGE)->keywordUrl);
        self::assertNull($this->firstRow(self::RESTRICTED_EDITOR)->keywordUrl);

        $this->writeSite('zero', 1, []);
        self::assertNull($this->firstRow(self::ADMIN)->keywordUrl);
    }

    #[Test]
    public function prefillsTheKeywordInThePageForm(): void
    {
        $this->setUpAdmin();

        self::assertSame('laptop, tablet stand', $this->compilePageForm([KeywordPrefill::PARAMETER => 'tablet stand'])['keywords']);
        self::assertSame('laptop', $this->compilePageForm([KeywordPrefill::PARAMETER => 'Laptop'])['keywords']);
        self::assertSame('laptop', $this->compilePageForm([])['keywords']);
    }

    #[Test]
    public function hidesDismissedPhrasesUntilTheyAreSearchedAgainAfterTheConfiguredDays(): void
    {
        $this->writeSite('zero', 1, [FeatureSettings::ZERO_RESULTS_DISMISS_DAYS => 30]);
        $this->searchOnDays('tablet stand', [40, 50]);
        $this->searchOnDays('docking station', [40, 50]);
        $this->setUpBackendUser(self::EDITOR);
        $report = $this->get(ZeroResultReport::class);

        self::assertTrue($report->dismiss($GLOBALS['BE_USER'], $this->zeroSite(), self::STORAGE, 0, 'tablet stand'));
        self::assertTrue($report->dismiss($GLOBALS['BE_USER'], $this->zeroSite(), self::STORAGE, 0, 'docking station'));
        self::assertSame([], $this->report(self::EDITOR));

        $this->ageDismissals(20);
        $this->searchOnDays('tablet stand', [5, 15]);
        self::assertSame([], $this->report(self::EDITOR), 'Hidden while dismissed less than 30 days ago');

        $this->ageDismissals(35);
        $rows = $this->report(self::EDITOR);
        self::assertSame(['tablet stand'], $this->phrases($rows), 'Searches before the dismissal do not count');
        self::assertSame(2, $rows[0]->searches);
    }

    #[Test]
    public function dismissesEverySpellingTheStatisticsCountAsOnePhrase(): void
    {
        $this->searchOnDays('cafe', [1, 9]);
        $this->searchOnDays('café', [5]);
        $this->setUpBackendUser(self::EDITOR);

        self::assertSame(3, $this->firstRow(self::EDITOR)->searches);
        self::assertTrue($this->get(ZeroResultReport::class)->dismiss($GLOBALS['BE_USER'], $this->zeroSite(), self::STORAGE, 0, 'café'));
        self::assertSame([], $this->report(self::EDITOR));
    }

    #[Test]
    public function dismissesOnlyPhrasesTheEditorSeesOnStartingPointsTheEditorMayEdit(): void
    {
        $this->searchOnDays('read only', [1, 9], startingPoint: self::READ_ONLY_STORAGE);
        $this->searchOnDays('members only', [1, 9], page: self::MEMBER_SEARCH_PAGE);
        $this->setUpBackendUser(self::EDITOR);
        $report = $this->get(ZeroResultReport::class);

        self::assertFalse($this->firstRow(self::EDITOR)->dismissible);
        self::assertFalse($report->dismiss($GLOBALS['BE_USER'], $this->zeroSite(), self::READ_ONLY_STORAGE, 0, 'read only'));
        self::assertFalse($report->dismiss($GLOBALS['BE_USER'], $this->zeroSite(), self::OTHER_STORAGE, 0, 'read only'));
        self::assertFalse($report->dismiss($GLOBALS['BE_USER'], $this->zeroSite(), self::STORAGE, 0, 'members only'));
        self::assertSame(['read only'], $this->phrases($this->report(self::EDITOR)));
        self::assertSame(['members only', 'read only'], $this->phrases($this->report(self::ADMIN)));
    }

    /**
     * @param list<int> $daysAgo
     */
    private function searchOnDays(string $phrase, array $daysAgo, int $language = 0, int $startingPoint = self::STORAGE, ?int $page = self::SEARCH_PAGE, int $hits = 0): void
    {
        foreach ($daysAgo as $days) {
            $this->search($phrase, time() - $days * self::DAY, $language, $startingPoint, $page, $hits);
        }
    }

    /**
     * Writes the rows ke_search writes for a search: the phrase on the first
     * starting point and each word with the page of the plugin.
     */
    private function search(string $phrase, int $tstamp, int $language = 0, int $startingPoint = self::STORAGE, ?int $page = self::SEARCH_PAGE, int $hits = 0): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_search')->insert('tx_kesearch_stat_search', [
            'pid' => $startingPoint,
            'searchphrase' => $phrase,
            'tstamp' => $tstamp,
            'hits' => $hits,
            'language' => $language,
        ]);
        if ($page === null) {
            return;
        }
        foreach (explode(' ', $phrase) as $word) {
            $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_word')->insert('tx_kesearch_stat_word', [
                'pid' => $startingPoint,
                'word' => $word,
                'tstamp' => $tstamp + 1,
                'pageid' => $page,
                'resultsfound' => $hits > 0 ? 1 : 0,
                'language' => $language,
            ]);
        }
    }

    private function ageDismissals(int $days): void
    {
        $this->getConnectionPool()->getConnectionForTable(ZeroResultPhraseRepository::DISMISSED_TABLE)
            ->update(ZeroResultPhraseRepository::DISMISSED_TABLE, ['tstamp' => time() - $days * self::DAY], ['pid' => self::STORAGE]);
    }

    /**
     * @return list<ReportRow>
     */
    private function report(int $userId, int $languageId = 0, int $selectedPage = self::KEYWORD_PAGE): array
    {
        $user = $this->setUpBackendUser($userId);
        $site = $this->get(SiteFinder::class)->getSiteByPageId($selectedPage);
        $page = BackendUtility::getRecord('pages', $selectedPage);

        return $this->get(ZeroResultReport::class)->build($user, $site, $languageId, $page, self::RETURN_URL);
    }

    private function firstRow(int $userId, int $languageId = 0, int $selectedPage = self::KEYWORD_PAGE): ReportRow
    {
        $rows = $this->report($userId, $languageId, $selectedPage);
        self::assertNotSame([], $rows);

        return $rows[0];
    }

    private function setUpAdmin(): BackendUserAuthentication
    {
        $user = $this->setUpBackendUser(self::ADMIN);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);

        return $user;
    }

    /**
     * @param array<string, string> $queryParams
     * @return array<string, mixed>
     */
    private function compilePageForm(array $queryParams): array
    {
        $request = (new ServerRequest('https://zero.example.com/typo3/record/edit'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withQueryParams($queryParams);

        return $this->get(FormDataCompiler::class)->compile(
            ['request' => $request, 'tableName' => 'pages', 'vanillaUid' => self::KEYWORD_PAGE, 'command' => 'edit'],
            $this->get(TcaDatabaseRecord::class),
        )['databaseRow'];
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    private function queryOf(string $url, array $keys): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

        return array_intersect_key($query, array_flip($keys));
    }

    /**
     * @param list<ReportRow> $rows
     * @return list<string>
     */
    private function phrases(array $rows): array
    {
        return array_map(static fn (ReportRow $row): string => $row->phrase, $this->sortByPhrase($rows));
    }

    /**
     * @param list<ReportRow> $rows
     * @return list<ReportRow>
     */
    private function sortByPhrase(array $rows): array
    {
        usort($rows, static fn (ReportRow $a, ReportRow $b): int => $a->phrase <=> $b->phrase);

        return $rows;
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeSite(string $identifier, int $rootPageId, array $settings): void
    {
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write($identifier, [
            'base' => 'https://' . $identifier . '.example.com/',
            'rootPageId' => $rootPageId,
            'dependencies' => ['xima/kesearch-extended'],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ],
        ]);
        $settingsTree = [];
        foreach ($settings + [FeatureSettings::AUTOCOMPLETE_PHRASES_MIN_DAYS => 2] as $path => $value) {
            $settingsTree = ArrayUtility::setValueByPath($settingsTree, $path, $value, '.');
        }
        $siteWriter->writeSettings($identifier, $settingsTree);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }

    private function zeroSite(): Site
    {
        return $this->get(SiteFinder::class)->getSiteByIdentifier('zero');
    }
}
