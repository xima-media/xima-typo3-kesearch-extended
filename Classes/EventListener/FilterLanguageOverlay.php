<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\EventListener;

use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Domain\Event\BeforeRecordLanguageOverlayEvent;

/**
 * Translates the ke_search filters and filter options in site languages with
 * the fallback type "free".
 *
 * That fallback type turns record overlays off, so ke_search would render the
 * filters in the default language even where translations exist. Overlays are
 * switched on for these two tables only; "mixed" keeps the default language for
 * records without a translation.
 */
final class FilterLanguageOverlay
{
    private const TABLES = [
        'tx_kesearch_filters',
        'tx_kesearch_filteroptions',
    ];

    public function __invoke(BeforeRecordLanguageOverlayEvent $event): void
    {
        if (!in_array($event->getTable(), self::TABLES, true)) {
            return;
        }

        $languageAspect = $event->getLanguageAspect();

        if ($languageAspect->doOverlays()) {
            return;
        }

        $event->setLanguageAspect(new LanguageAspect(
            $languageAspect->getId(),
            $languageAspect->getContentId(),
            LanguageAspect::OVERLAYS_MIXED,
            $languageAspect->getFallbackChain()
        ));
    }
}
