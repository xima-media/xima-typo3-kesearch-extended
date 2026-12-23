<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FilterLanguageOverlayTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function translatesFiltersInALanguageWithoutOverlays(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/filters.csv');
        $filter = $this->getConnectionPool()
            ->getConnectionForTable('tx_kesearch_filters')
            ->select(['*'], 'tx_kesearch_filters', ['uid' => 1])
            ->fetchAssociative();
        self::assertIsArray($filter);

        $translatedFilter = $this->get(PageRepository::class)->getLanguageOverlay(
            'tx_kesearch_filters',
            $filter,
            new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_OFF)
        );

        self::assertSame('Thema', $translatedFilter['title'] ?? null);
    }
}
