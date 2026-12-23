<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Event\ModifyFieldValuesBeforeStoringEvent;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\EventListener\StoreRankingFactor;

final class StoreRankingFactorTest extends UnitTestCase
{
    private const FIELD = 'tx_ximatypo3kesearchextended_ranking';

    private const APPLY_TO_FILES = 'tx_ximatypo3kesearchextended_ranking_files';

    /**
     * Page first, as RootlineUtility::get() returns it.
     */
    private const ROOTLINE_WITH_SECTION_FACTOR = [
        2 => ['uid' => 30, self::FIELD => null],
        1 => ['uid' => 20, self::FIELD => '2.00'],
        0 => ['uid' => 10, self::FIELD => '3.00'],
    ];

    private const ROOTLINE_WITHOUT_FACTOR = [
        1 => ['uid' => 30, self::FIELD => null],
        0 => ['uid' => 10, self::FIELD => null],
    ];

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, array<int, array<string, mixed>>|null, string}>
     */
    public static function factorDataProvider(): array
    {
        return [
            'page takes the nearest factor of its rootline' => [
                ['type' => 'page', self::FIELD => '1.50'],
                ['type' => 'page', 'targetpid' => '30'],
                self::ROOTLINE_WITH_SECTION_FACTOR,
                '2.00',
            ],
            'page without factor in its rootline takes the configuration factor' => [
                ['type' => 'page', self::FIELD => '1.50'],
                ['type' => 'page', 'targetpid' => '30'],
                self::ROOTLINE_WITHOUT_FACTOR,
                '1.50',
            ],
            'file stays neutral by default' => [
                ['type' => 'page', self::FIELD => '1.50'],
                ['type' => 'file:pdf', 'targetpid' => '30'],
                null,
                '1.00',
            ],
            'file ranks like its page when the configuration applies the factor to files' => [
                ['type' => 'page', self::FIELD => '1.50', self::APPLY_TO_FILES => 1],
                ['type' => 'file:pdf', 'targetpid' => '30'],
                self::ROOTLINE_WITH_SECTION_FACTOR,
                '2.00',
            ],
            'file of a file indexer takes the configuration factor when applied to files' => [
                ['type' => 'file', self::FIELD => '1.20', self::APPLY_TO_FILES => 1],
                ['type' => 'file:pdf', 'targetpid' => '30'],
                null,
                '1.20',
            ],
            'record takes the configuration factor regardless of its target page' => [
                ['type' => 'tx_news', self::FIELD => '0.50'],
                ['type' => 'tx_news', 'targetpid' => '30'],
                null,
                '0.50',
            ],
            'configuration without factor is neutral' => [
                ['type' => 'tx_news'],
                ['type' => 'tx_news', 'targetpid' => '30'],
                null,
                '1.00',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $indexerConfig
     * @param array<string, mixed> $fieldValues
     * @param array<int, array<string, mixed>>|null $rootline null when no rootline must be looked up
     */
    #[Test]
    #[DataProvider('factorDataProvider')]
    public function storesTheRankingFactor(array $indexerConfig, array $fieldValues, ?array $rootline, string $expected): void
    {
        if ($rootline !== null) {
            $rootlineUtility = self::createStub(RootlineUtility::class);
            $rootlineUtility->method('get')->willReturn($rootline);
            GeneralUtility::addInstance(RootlineUtility::class, $rootlineUtility);
        }

        $event = new ModifyFieldValuesBeforeStoringEvent($indexerConfig, $fieldValues);
        (new StoreRankingFactor())($event);

        self::assertSame($expected, $event->getFieldValues()[self::FIELD]);
    }
}
