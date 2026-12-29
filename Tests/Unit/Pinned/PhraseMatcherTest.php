<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Pinned;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xima\XimaTypo3KesearchExtended\Pinned\PhraseMatcher;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;

final class PhraseMatcherTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function searchProvider(): array
    {
        return [
            'as entered' => ['Öffnungszeiten Büro', true],
            'other case' => ['öffnungszeiten BÜRO', true],
            'whitespace' => ["  Öffnungszeiten \t Büro ", true],
            'quotes' => ['"Öffnungszeiten Büro"', true],
            'operators' => ['+Öffnungszeiten +Büro*', true],
            'operator before quotes' => ['+"Öffnungszeiten Büro"', true],
            'operator after quotes' => ['"Öffnungszeiten Büro"*', true],
            'part of the phrase' => ['Öffnungszeiten', false],
            'more words' => ['Öffnungszeiten Büro Berlin', false],
            'other order' => ['Büro Öffnungszeiten', false],
            'excluded word' => ['Öffnungszeiten -Büro', false],
            'nothing' => ['', false],
            'only operators' => ['" "', false],
        ];
    }

    #[Test]
    #[DataProvider('searchProvider')]
    public function comparesTheWholePhrase(string $search, bool $expected): void
    {
        self::assertSame($expected, (new PhraseMatcher($search, []))->isOneOf(['Kontakt', 'Öffnungszeiten  büro']));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function synonymProvider(): array
    {
        return [
            'one term' => ['notebook', 'laptop', true],
            'term in a phrase' => ['buy Notebook now', 'buy laptop now', true],
            'quoted phrase' => ['"buy notebook now"', 'buy laptop now', true],
            'tab after the term' => ["notebook\tbag", 'laptop', false],
            'tab between the words' => ["notebook\tbag", 'laptop bag', true],
            'term with several words' => ['buy portable computer now', 'buy laptop now', true],
            'several words in the phrase' => ['buy laptop now', 'buy portable computer now', true],
            'two groups' => ['notebook bike', 'laptop bicycle', true],
            'one-way from the first term' => ['cycling', 'mountain biking', true],
            'not back to the first term' => ['mountain biking', 'cycling', false],
            'other words' => ['buy notebook', 'sell laptop', false],
            'more words in the phrase' => ['notebook', 'laptop bag', false],
            'excluded word' => ['bag -notebook', 'bag laptop', false],
        ];
    }

    #[Test]
    #[DataProvider('synonymProvider')]
    public function replacesTermsWithSynonyms(string $search, string $phrase, bool $expected): void
    {
        $groups = array_values(array_filter([
            SynonymGroup::fromRecord("laptop\nnotebook\nportable computer", SynonymGroup::MODE_EQUIVALENT),
            SynonymGroup::fromRecord("bike\nbicycle", SynonymGroup::MODE_EQUIVALENT),
            SynonymGroup::fromRecord("cycling\nmountain biking", SynonymGroup::MODE_ONE_WAY),
        ]));

        self::assertSame($expected, (new PhraseMatcher($search, $groups))->isSynonymOfOneOf(['contact', $phrase]));
    }
}
