<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\WordParts;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\WordParts\WordParts;

final class WordPartsTest extends UnitTestCase
{
    #[Test]
    public function keepsTheTextsAndAddsEveryWordEndingOfTheMinimumLength(): void
    {
        self::assertSame('Hamburg Burg Hafen amburg mburg burg afen', WordParts::build('Hamburg', 'Burg Hafen'));
    }

    #[Test]
    public function addsEveryEndingOnceAndFoldsCase(): void
    {
        self::assertSame('Wasserburg. wasserburg! asserburg sserburg serburg erburg rburg burg', WordParts::build('Wasserburg.', '', 'wasserburg!'));
    }

    #[Test]
    public function splitsWordsAtEveryCharacterThatIsNoLetterOrDigit(): void
    {
        self::assertSame('Straßen-Bahnhof traßen raßen aßen ahnhof hnhof nhof', WordParts::build('Straßen-Bahnhof'));
    }

    #[Test]
    public function emptyTextsHaveNoWordParts(): void
    {
        self::assertSame('', WordParts::build('', ' '));
    }
}
