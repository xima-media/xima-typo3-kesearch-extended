<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ranking;

use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;

final class BoostKeywordsTest extends FunctionalTestCase
{
    use SearchIndexTrait;
    use SiteTrait;

    protected array $testExtensionsToLoad = [
        'georgringer/news',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        $this->get(Context::class)->setAspect('language', new LanguageAspect(0));
        parent::tearDown();
    }

    #[Test]
    public function indexingStoresTheKeywordsOfEachLanguage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/keywords.csv');
        $this->createSite('keywords', 1, []);
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        GeneralUtility::makeInstance(IndexerRunner::class)->startIndexing(false);

        self::assertSame(
            [
                'Contact' => '',
                'Eröffnung' => 'Band, Feier',
                'Messe' => 'Ausstellung',
                'Opening' => 'ribbon, ceremony',
                'Trade fair' => 'exhibition, trade show',
            ],
            $this->indexedKeywords()
        );
    }

    #[Test]
    public function keywordsDoNotChangeTheResultsByDefault(): void
    {
        $this->importIndexWithKeywords();

        self::assertSame(
            $this->withoutExtension(fn (): array => $this->searchScores('notebook')),
            $this->searchScores('notebook')
        );
        self::assertSame([], $this->searchScores('study'));
    }

    #[Test]
    public function exactKeywordLiftsTheResult(): void
    {
        $this->importIndexWithKeywords();
        self::assertSame(['Notebook fair', 'Shoulder bag'], array_keys($this->searchScores('notebook')));

        $this->setRequestSite($this->createSite('boost', 1, [FeatureSettings::BOOST_KEYWORDS => true]));

        self::assertSame(['Shoulder bag', 'Notebook fair'], array_keys($this->searchScores('notebook')));
    }

    #[Test]
    public function keywordFindsAResultWithoutTheWordInItsText(): void
    {
        $this->importIndexWithKeywords();
        $this->setRequestSite($this->createSite('boost', 1, [FeatureSettings::BOOST_KEYWORDS => true]));

        self::assertSame(['Library'], array_keys($this->searchScores('study')));
        self::assertSame(['event' => 1], $this->tagCounts('study'));
    }

    #[Test]
    public function weightScalesTheBoost(): void
    {
        $this->importIndexWithKeywords();
        $scores = [];
        foreach ([0, 1, 3] as $weight) {
            $this->setRequestSite($this->createSite('weight-' . $weight, 1, [FeatureSettings::BOOST_KEYWORDS => true, FeatureSettings::BOOST_KEYWORDS_WEIGHT => $weight]));
            $scores[$weight] = $this->searchScores('notebook')['Shoulder bag'];
        }

        self::assertGreaterThan($scores[0], $scores[1]);
        self::assertEqualsWithDelta(3 * ($scores[1] - $scores[0]), $scores[3] - $scores[0], 0.0001);
    }

    #[Test]
    public function rankingFactorWeightsTheBoostedScore(): void
    {
        $this->importIndexWithKeywords();
        $this->setRequestSite($this->createSite('boost', 1, [FeatureSettings::BOOST_KEYWORDS => true]));
        $boostedScores = $this->searchScores('notebook');
        self::assertSame(['Shoulder bag', 'Notebook fair'], array_keys($boostedScores));
        $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', [RankingField::FACTOR => '0.10'], ['uid' => 2]);

        $scores = $this->searchScores('notebook');

        self::assertEqualsWithDelta($boostedScores['Shoulder bag'] * 0.1, $scores['Shoulder bag'], 0.0001);
        self::assertSame(['Notebook fair', 'Shoulder bag'], array_keys($scores));
    }

    #[Test]
    public function translationIsFoundByItsOwnKeywords(): void
    {
        $this->importIndexWithKeywords();
        $this->setRequestSite($this->createSite('boost', 1, [FeatureSettings::BOOST_KEYWORDS => true]));

        $this->get(Context::class)->setAspect('language', new LanguageAspect(1));
        self::assertSame(['Bibliothek'], array_keys($this->searchScores('lernen')));
        self::assertSame([], $this->searchScores('study'));

        $this->get(Context::class)->setAspect('language', new LanguageAspect(0));
        self::assertSame([], $this->searchScores('lernen'));
    }

    private function importIndexWithKeywords(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        $connection->update('tx_kesearch_index', [RankingField::KEYWORDS => 'notebook, bag'], ['uid' => 2]);
        $connection->update('tx_kesearch_index', [RankingField::KEYWORDS => 'study'], ['uid' => 3]);
        $connection->insert('tx_kesearch_index', [
            'pid' => 20,
            'title' => 'Bibliothek',
            'content' => 'Ein neuer Lesesaal',
            'type' => 'page',
            'language' => 1,
            RankingField::KEYWORDS => 'lernen',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function indexedKeywords(): array
    {
        $rows = $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_index')
            ->select(['title', RankingField::KEYWORDS], 'tx_kesearch_index')
            ->fetchAllKeyValue();
        ksort($rows);

        return array_map(strval(...), $rows);
    }
}
