<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ranking;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\BoostKeywordsModifier;
use Xima\XimaTypo3KesearchExtended\Ranking\KeywordsSchema;

final class BoostKeywordsModifierTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function addsTheWeightedKeywordRelevance(): void
    {
        $this->enableBoostKeywords();

        self::assertSame(
            '(MATCH (title) AGAINST (\'notebook\') + 1) + 1.500000 * MATCH (tx_kesearch_index.tx_ximatypo3kesearchextended_keywords) AGAINST (\'notebook\')',
            $this->createModifier()->modifyScore('MATCH (title) AGAINST (\'notebook\') + 1', "'notebook'")
        );
    }

    #[Test]
    public function keepsTheScoreByDefault(): void
    {
        self::assertSame(
            'MATCH (title) AGAINST (\'notebook\')',
            $this->createModifier()->modifyScore('MATCH (title) AGAINST (\'notebook\')', "'notebook'")
        );
    }

    #[Test]
    public function keepsTheScoreWithoutTheKeywordsIndex(): void
    {
        $this->enableBoostKeywords();

        self::assertSame(
            'MATCH (title) AGAINST (\'notebook\')',
            $this->createModifier(false)->modifyScore('MATCH (title) AGAINST (\'notebook\')', "'notebook'")
        );
    }

    private function createModifier(bool $hasKeywordsIndex = true): BoostKeywordsModifier
    {
        $keywordsSchema = self::createStub(KeywordsSchema::class);
        $keywordsSchema->method('hasKeywordsIndex')->willReturn($hasKeywordsIndex);

        return new BoostKeywordsModifier(new FeatureSettings(), $keywordsSchema);
    }

    private function enableBoostKeywords(): void
    {
        $site = new Site('keywords', 1, ['settings' => ['kesearchExtended' => ['boostKeywords' => ['enabled' => true, 'weight' => 1.5]]]]);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://keywords.example.com/'))->withAttribute('site', $site);
    }
}
