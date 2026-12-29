<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ranking;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ranking\FreshnessRule;

final class FreshnessRuleTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, array{string, int, float, string}}>
     */
    public static function readableEntryProvider(): array
    {
        return [
            'defaults' => ['news half-life=180', ['news', 180, 0.25, 'sortdate']],
            'all options in any order' => ["  file:pdf  date=crdate\tminimum=0 half-life=1 ", ['file:pdf', 1, 0.0, 'crdate']],
            'no loss of weight' => ['external_main.docs half-life=30 minimum=1', ['external_main.docs', 30, 1.0, 'sortdate']],
        ];
    }

    /**
     * @param array{string, int, float, string} $expected
     */
    #[Test]
    #[DataProvider('readableEntryProvider')]
    public function readsAnEntry(string $entry, array $expected): void
    {
        $rule = FreshnessRule::fromSetting($entry);

        self::assertNotNull($rule);
        self::assertSame($expected, [$rule->type, $rule->halfLifeInDays, $rule->minimum, $rule->dateColumn]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableEntryProvider(): array
    {
        return [
            'empty' => [''],
            'no half-life' => ['news'],
            'half-life of zero' => ['news half-life=0'],
            'negative half-life' => ['news half-life=-5'],
            'half-life with a unit' => ['news half-life=6months'],
            'minimum above 1' => ['news half-life=30 minimum=2'],
            'negative minimum' => ['news half-life=30 minimum=-0.1'],
            'minimum without a value' => ['news half-life=30 minimum'],
            'unknown option' => ['news half-life=30 maximum=1'],
        ];
    }

    #[Test]
    #[DataProvider('unreadableEntryProvider')]
    public function rejectsAnEntryItCannotRead(string $entry): void
    {
        self::assertNull(FreshnessRule::fromSetting($entry));
    }
}
