<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai\Synonym;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymPrompt;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggestionFailedException;

final class SynonymPromptTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function replyProvider(): array
    {
        return [
            'list' => ['["notebook", "portable computer"]', ['notebook', 'portable computer']],
            'list in a code block' => ["Here you are:\n```json\n[\"notebook\"]\n```", ['notebook']],
            'no synonym' => ['[]', []],
            'brackets inside the list' => ['["notebook [13 inch]", ["sack"], "bag"]', ['notebook [13 inch]', 'bag']],
            'phrase itself and duplicates' => ['["Laptop", "Notebook", "notebook"]', ['Notebook']],
            'search operators and line breaks' => ['["+notebook", "-old \"computer\"*", "a\nb"]', ['notebook', 'old computer', 'a b']],
            'no strings, empty and too long terms' => ['[1, "", "' . str_repeat('x', 51) . '", "notebook"]', ['notebook']],
            'at most five' => ['["a1","a2","a3","a4","a5","a6"]', ['a1', 'a2', 'a3', 'a4', 'a5']],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('replyProvider')]
    public function replyIsReadAsPlainTerms(string $reply, array $expected): void
    {
        self::assertSame($expected, SynonymPrompt::readReply($reply, 'laptop'));
    }

    #[Test]
    public function replyWithoutListFails(): void
    {
        $this->expectException(SynonymSuggestionFailedException::class);

        SynonymPrompt::readReply('I know notebook.', 'laptop');
    }
}
