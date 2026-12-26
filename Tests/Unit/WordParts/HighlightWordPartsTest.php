<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\WordParts;

use PHPUnit\Framework\Attributes\Test;
use Tpwd\KeSearch\Plugins\PluginBase;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\WordParts\HighlightWordParts;
use Xima\XimaTypo3KesearchExtended\WordParts\WordPartsConfiguration;

final class HighlightWordPartsTest extends UnitTestCase
{
    private const HIGHLIGHTED_BY_KE_SEARCH = [
        'title' => '<a href="/hamburg"><span class="hit">Burg</span> and Hamburg</a>',
        'teaser' => 'From <span class="hit">Burg</span>führung to Wasserburg',
    ];

    #[Test]
    public function highlightsSearchWordsInsideWordsLikeKeSearch(): void
    {
        $markers = $this->highlight(true, ['highlightSword' => 1], ['burg']);

        self::assertSame([
            'title' => '<a href="/hamburg"><span class="hit">Burg</span> and Ham<span class="hit">burg</span></a>',
            'teaser' => 'From <span class="hit">Burg</span>führung to Wasser<span class="hit">burg</span>',
        ], $markers);
    }

    #[Test]
    public function treatsLettersBeyondAsciiAsPartOfTheWord(): void
    {
        $markers = $this->highlight(true, ['highlightSword' => 1], ['ball'], ['title' => 'Fußball', 'teaser' => 'Über <span class="hit">Ball</span>spiele']);

        self::assertSame(['title' => 'Fuß<span class="hit">ball</span>', 'teaser' => 'Über <span class="hit">Ball</span>spiele'], $markers);
    }

    #[Test]
    public function leavesTheMarkersWithoutWordParts(): void
    {
        self::assertSame(self::HIGHLIGHTED_BY_KE_SEARCH, $this->highlight(false, ['highlightSword' => 1], ['burg']));
    }

    #[Test]
    public function leavesTheMarkersWithoutHighlighting(): void
    {
        self::assertSame(self::HIGHLIGHTED_BY_KE_SEARCH, $this->highlight(true, [], ['burg']));
    }

    #[Test]
    public function leavesWordsShorterThanAnyWordPart(): void
    {
        self::assertSame(self::HIGHLIGHTED_BY_KE_SEARCH, $this->highlight(true, ['highlightSword' => 1], ['urg']));
    }

    /**
     * @param array<string, mixed> $configuration
     * @param list<string> $searchWords
     * @param array<string, mixed> $markers
     * @return array<string, mixed>
     */
    private function highlight(bool $enabled, array $configuration, array $searchWords, array $markers = self::HIGHLIGHTED_BY_KE_SEARCH): array
    {
        $wordPartsConfiguration = self::createStub(WordPartsConfiguration::class);
        $wordPartsConfiguration->method('isEnabled')->willReturn($enabled);
        $pluginBase = self::createStub(PluginBase::class);
        $pluginBase->method('getConf')->willReturn($configuration);
        $pluginBase->swords = $searchWords;

        (new HighlightWordParts($wordPartsConfiguration))->additionalResultMarker($markers, [], $pluginBase);

        return $markers;
    }
}
