<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\EventListener;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Event\MatchColumnsEvent;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\EventListener\AddKeywordsToMatchColumns;

final class AddKeywordsToMatchColumnsTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function addsTheKeywordsToTheDefaultColumns(): void
    {
        $this->enableBoostKeywords(true);
        $event = new MatchColumnsEvent('title,content,hidden_content');

        (new AddKeywordsToMatchColumns(new FeatureSettings(), self::createStub(LoggerInterface::class)))($event);

        self::assertSame('title,content,hidden_content,tx_ximatypo3kesearchextended_keywords', $event->getMatchColumns());
    }

    #[Test]
    public function keepsTheColumnsWhileSwitchedOff(): void
    {
        $this->enableBoostKeywords(false);
        $event = new MatchColumnsEvent('title,content,hidden_content');

        (new AddKeywordsToMatchColumns(new FeatureSettings(), self::createStub(LoggerInterface::class)))($event);

        self::assertSame('title,content,hidden_content', $event->getMatchColumns());
    }

    #[Test]
    public function keepsUnknownColumnsAndWarnsOnce(): void
    {
        $this->enableBoostKeywords(true);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $listener = new AddKeywordsToMatchColumns(new FeatureSettings(), $logger);
        $event = new MatchColumnsEvent('title,content');

        $listener($event);
        $listener($event);

        self::assertSame('title,content', $event->getMatchColumns());
    }

    private function enableBoostKeywords(bool $enabled): void
    {
        $site = new Site('keywords', 1, ['settings' => ['kesearchExtended' => ['boostKeywords' => ['enabled' => $enabled]]]]);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://keywords.example.com/'))->withAttribute('site', $site);
    }
}
