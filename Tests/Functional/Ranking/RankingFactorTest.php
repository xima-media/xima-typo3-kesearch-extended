<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ranking;

use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Indexer\IndexerRunner;
use Tpwd\KeSearch\Service\SearchService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

final class RankingFactorTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function neutralFactorKeepsTheOrderOfKeSearch(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');

        self::assertSame(['Notebook fair', 'Shoulder bag'], $this->searchTitles('notebook'));
    }

    #[Test]
    public function higherFactorMovesAWeakerMatchUp(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/index.csv');
        $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', [RankingField::FACTOR => '10.00'], ['uid' => 2]);

        self::assertSame(['Shoulder bag', 'Notebook fair'], $this->searchTitles('notebook'));
    }

    #[Test]
    public function indexingStoresTheFactorInheritedFromTheSectionPage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/search.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        GeneralUtility::makeInstance(IndexerRunner::class)->startIndexing(false);

        self::assertSame(
            ['Page in section' => 2.0, 'Page outside' => 1.0],
            $this->indexedFactors('Page in section', 'Page outside')
        );
    }

    /**
     * @return list<string>
     */
    private function searchTitles(string $searchWord): array
    {
        $result = $this->get(SearchService::class)->search(SearchRequest::fromArray([
            'searchWord' => $searchWord,
            'startingPoints' => '20',
            'conf' => [
                'resultsPerPage' => 10,
                'filters' => '',
                'hiddenfilters' => '',
                'sortByAdmin' => 'score desc',
                'sortWithoutSearchword' => 'sortdate desc',
            ],
        ]));

        return array_column($result->getResults(), 'title');
    }

    /**
     * @return array<string, float>
     */
    private function indexedFactors(string ...$titles): array
    {
        $factors = [];
        foreach ($titles as $title) {
            $factors[$title] = (float)$this->getConnectionPool()
                ->getConnectionForTable('tx_kesearch_index')
                ->select([RankingField::FACTOR], 'tx_kesearch_index', ['title' => $title])
                ->fetchOne();
        }

        return $factors;
    }
}
