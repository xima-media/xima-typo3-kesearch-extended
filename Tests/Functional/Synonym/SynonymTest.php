<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Synonym;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Service\SearchService;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;

final class SynonymTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/synonyms.csv');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        $this->get(Context::class)->setAspect('language', new LanguageAspect(0));
        $this->deleteSites();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searchWordProvider(): array
    {
        return [
            'equivalent term' => ['notebook', ['Office laptop', 'Travel notebook']],
            'other term of the same group' => ['laptop', ['Office laptop', 'Travel notebook']],
            'term in other case' => ['NoteBook', ['Office laptop', 'Travel notebook']],
            'multi-word term' => ['portable computer', ['Office laptop', 'Travel notebook']],
            'multi-word term as phrase' => ['"portable computer"', ['Office laptop', 'Travel notebook']],
            'abbreviation below the minimum length' => ['pc', ['Desktop']],
            'abbreviation next to a plain word' => ['pc desk', ['Desktop']],
            'first term of a one-way group' => ['cycling', ['Bicycle', 'Cycling tour']],
            'other term of a one-way group' => ['bicycle', ['Bicycle']],
            'term with special characters' => ['e-mail', ['Subscription']],
            'group with special characters' => ['inbox', ['Subscription']],
            'hidden group' => ['flowers', ['Garden']],
            'group on a page outside the starting points' => ['garden', ['Garden']],
        ];
    }

    /**
     * @param list<string> $expectedTitles
     */
    #[Test]
    #[DataProvider('searchWordProvider')]
    public function searchFindsTheTermsOfMatchingGroups(string $searchWord, array $expectedTitles): void
    {
        self::assertSame($expectedTitles, $this->sortedTitles($searchWord));
    }

    #[Test]
    public function searchWithoutSynonymsMissesTheOtherTerms(): void
    {
        self::assertSame(['Travel notebook'], $this->withoutExtension(fn (): array => $this->sortedTitles('notebook')));
        self::assertSame(['Desktop'], $this->withoutExtension(fn (): array => $this->sortedTitles('portable computer')));
    }

    #[Test]
    public function wordsWithoutGroupStayAsInKeSearch(): void
    {
        foreach (['docking', 'docking station', 'travel -silent', '"reading room"', 'every week'] as $searchWord) {
            self::assertSame(
                $this->withoutExtension(fn (): array => $this->searchScores($searchWord)),
                $this->searchScores($searchWord),
                $searchWord
            );
        }
    }

    #[Test]
    public function searchWordsInAndModeRequireOneTermOfEachGroup(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ke_search']['enableExplicitAnd'] = '1';

        self::assertSame(['Office laptop'], $this->sortedTitles('notebook docking'));
        self::assertSame(['Office laptop', 'Travel notebook'], $this->sortedTitles('portable computer'));
        self::assertSame([], $this->sortedTitles('notebook bicycle'));
    }

    #[Test]
    public function searchWordsInOrModeNeedOnlyOneMatch(): void
    {
        self::assertSame(['Office laptop', 'Travel notebook'], $this->sortedTitles('notebook docking'));
    }

    #[Test]
    public function excludedTermExcludesTheWholeGroup(): void
    {
        self::assertSame(['Office laptop'], $this->withoutExtension(fn (): array => $this->sortedTitles('docking -notebook')));
        self::assertSame([], $this->sortedTitles('docking -notebook'));
    }

    #[Test]
    public function synonymsRaiseTheScoreOfTheOtherTerms(): void
    {
        $scores = $this->searchScores('notebook');

        self::assertGreaterThan(0.0, $scores['Office laptop']);
    }

    #[Test]
    public function groupOnlyAppliesToItsLanguage(): void
    {
        self::assertSame(['Office laptop', 'Travel notebook'], $this->sortedTitles('laptop'));

        $this->get(Context::class)->setAspect('language', new LanguageAspect(1));

        self::assertSame(['Reisebegleiter'], $this->sortedTitles('laptop'));
        self::assertSame(['Desktop'], $this->sortedTitles('pc'), 'Groups for all languages apply as well.');
    }

    #[Test]
    public function settingOfTheSiteOfTheSearchApplies(): void
    {
        $on = $this->createSite('synonyms-on', 1, [FeatureSettings::SYNONYMS => true]);
        $off = $this->createSite('synonyms-off', 2, [FeatureSettings::SYNONYMS => false]);

        $this->setRequestSite($on);
        self::assertSame(['Travel notebook'], $this->titlesOfSearchWithRequest($this->requestOf($off)));
        self::assertSame(['Office laptop', 'Travel notebook'], $this->titlesOfSearchWithRequest(null));

        $this->setRequestSite($off);
        self::assertSame(['Office laptop', 'Travel notebook'], $this->titlesOfSearchWithRequest($this->requestOf($on)));
        self::assertSame(['Travel notebook'], $this->titlesOfSearchWithRequest(null));
        self::assertSame(['Travel notebook'], $this->titlesOfSearchWithRequest(new ServerRequest('https://example.com/')));
    }

    private function requestOf(Site $site): ServerRequest
    {
        return (new ServerRequest($site->getBase()))->withAttribute('site', $site);
    }

    /**
     * @return list<string>
     */
    private function titlesOfSearchWithRequest(?ServerRequest $request): array
    {
        $searchRequest = new SearchRequest(
            searchWord: 'notebook',
            startingPoints: '20',
            conf: ['resultsPerPage' => 10, 'filters' => '', 'hiddenfilters' => '', 'sortByAdmin' => 'title', 'sortWithoutSearchword' => 'sortdate desc'],
            request: $request,
        );

        return array_column($this->get(SearchService::class)->search($searchRequest)->getResults(), 'title');
    }

    /**
     * @return list<string>
     */
    private function sortedTitles(string $searchWord): array
    {
        $titles = array_keys($this->searchScores($searchWord));
        sort($titles);

        return $titles;
    }
}
