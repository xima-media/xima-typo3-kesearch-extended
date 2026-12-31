<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Autocomplete;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Autocomplete\CanonicalSpellings;

final class CanonicalSpellingsTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function letters(): iterable
    {
        yield 'no accent' => ['e', ['e']];
        yield 'one accent' => ["\u{EA}", ["\u{EA}", "e\u{302}"]];
        yield 'marks with a fixed order' => ["\u{1EC5}", ["\u{1EC5}", "\u{EA}\u{303}", "e\u{302}\u{303}"]];
        yield 'marks in any order' => ["\u{1EAD}", ["\u{1EAD}", "\u{E2}\u{323}", "\u{1EA1}\u{302}", "a\u{323}\u{302}", "a\u{302}\u{323}"]];
        yield 'letter that is never composed' => ["\u{921}\u{93C}", ["\u{95C}", "\u{921}\u{93C}"]];
        yield 'letter with two composed characters' => ["\u{C5}", ["\u{C5}", "\u{212B}", "A\u{30A}"]];
    }

    /**
     * @param list<string> $spellings
     */
    #[Test]
    #[DataProvider('letters')]
    public function findsAllSpellingsFromEachOfThem(string $letter, array $spellings): void
    {
        $canonicalSpellings = new CanonicalSpellings();

        self::assertContains($letter, $spellings);
        foreach ($spellings as $spelling) {
            self::assertEqualsCanonicalizing($spellings, $canonicalSpellings->of($spelling));
        }
    }

    #[Test]
    public function limitsTheSpellingsOfStackedMarks(): void
    {
        $spellings = (new CanonicalSpellings())->of("a\u{334}\u{321}\u{345}\u{323}\u{302}\u{31B}\u{315}\u{35C}\u{35D}");

        self::assertLessThan(200, count($spellings));
    }
}
