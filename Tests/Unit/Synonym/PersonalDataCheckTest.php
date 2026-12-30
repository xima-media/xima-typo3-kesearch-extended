<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Synonym;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xima\XimaTypo3KesearchExtended\Synonym\PersonalDataCheck;

final class PersonalDataCheckTest extends TestCase
{
    #[Test]
    #[DataProvider('suspiciousPhrases')]
    public function suspiciousPhrasesAreRecognised(string $phrase): void
    {
        self::assertTrue(PersonalDataCheck::isSuspicious($phrase));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function suspiciousPhrases(): iterable
    {
        yield 'e-mail address' => ['erika@example.com'];
        yield 'e-mail address without domain' => ['erika@localhost'];
        yield 'masked e-mail address' => ['erika (at) example'];
        yield 'masked e-mail address in brackets' => ['erika[AT]example'];
        yield 'encoded e-mail address' => ['erika%40example'];
        yield 'full-width at sign' => ['erika＠example'];
        yield 'URL' => ['http://intranet/profile'];
        yield 'domain' => ['www.example.com'];
        yield 'domain with umlaut' => ['bücher.example'];
        yield 'domain with combining marks' => ['उदाहरण.भारत'];
        yield 'domain with ideographic full stop' => ['example。com'];
        yield 'domain with full-width full stop' => ['example．com'];
        yield 'domain with half-width ideographic full stop' => ['example｡com'];
        yield 'account name' => ['erika.mustermann'];
        yield 'phone number' => ['03511234567'];
        yield 'grouped phone number' => ['+49 (351) 12-34'];
        yield 'date of birth' => ['12.03.1985'];
        yield 'account number' => ['DE89 3704 0044'];
        yield 'postcode' => ['01099 dresden'];
        yield 'digits of another script' => ['٠٣٥١١'];
        yield 'sentence' => ['my neighbour is too loud'];
        yield 'invalid UTF-8' => ["caf\xE9"];
    }

    #[Test]
    #[DataProvider('harmlessPhrases')]
    public function harmlessPhrasesPass(string $phrase): void
    {
        self::assertFalse(PersonalDataCheck::isSuspicious($phrase));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function harmlessPhrases(): iterable
    {
        yield 'word' => ['laptop'];
        yield 'umlauts and hyphen' => ['Müllabfuhr-Termine'];
        yield 'year' => ['budget 2026'];
        yield 'four words' => ['apply for parking permit'];
        yield 'abbreviation' => ['z.B. laptop'];
    }
}
