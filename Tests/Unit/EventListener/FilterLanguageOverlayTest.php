<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\EventListener;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Domain\Event\BeforeRecordLanguageOverlayEvent;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\EventListener\FilterLanguageOverlay;

final class FilterLanguageOverlayTest extends UnitTestCase
{
    #[Test]
    public function switchesFilterTablesFromNoOverlaysToMixed(): void
    {
        foreach (['tx_kesearch_filters', 'tx_kesearch_filteroptions'] as $table) {
            $event = new BeforeRecordLanguageOverlayEvent($table, [], new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_OFF, [0]));

            (new FilterLanguageOverlay())($event);

            $languageAspect = $event->getLanguageAspect();
            self::assertSame(LanguageAspect::OVERLAYS_MIXED, $languageAspect->getOverlayType(), $table);
            self::assertSame(1, $languageAspect->getId(), $table);
            self::assertSame(1, $languageAspect->getContentId(), $table);
            self::assertSame([0], $languageAspect->getFallbackChain(), $table);
        }
    }

    #[Test]
    public function keepsTheLanguageAspectOfOtherTables(): void
    {
        $languageAspect = new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_OFF);
        $event = new BeforeRecordLanguageOverlayEvent('tt_content', [], $languageAspect);

        (new FilterLanguageOverlay())($event);

        self::assertSame($languageAspect, $event->getLanguageAspect());
    }

    #[Test]
    public function keepsOverlaysThatAreAlreadyOn(): void
    {
        $languageAspect = new LanguageAspect(2, 2, LanguageAspect::OVERLAYS_ON_WITH_FLOATING);
        $event = new BeforeRecordLanguageOverlayEvent('tx_kesearch_filters', [], $languageAspect);

        (new FilterLanguageOverlay())($event);

        self::assertSame($languageAspect, $event->getLanguageAspect());
    }
}
