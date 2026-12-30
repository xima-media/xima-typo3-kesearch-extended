<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\WordParts;

use Tpwd\KeSearch\Plugins\PluginBase;
use Tpwd\KeSearch\Utility\ContentUtility;

/**
 * ke_search highlights the search words where a word starts with them. While
 * word parts are on, this highlights them inside words too, with the same
 * markup.
 *
 * @internal
 */
final readonly class HighlightWordParts
{
    public function __construct(
        private WordPartsConfiguration $configuration,
    ) {
    }

    /**
     * @param array<string, mixed> $tempMarkerArray
     * @param array<string, mixed> $row
     */
    public function additionalResultMarker(array &$tempMarkerArray, array $row, PluginBase $pluginBase): void
    {
        $configuration = $pluginBase->getConf();
        $words = array_filter($pluginBase->swords, static fn (mixed $word): bool => is_string($word) && mb_strlen($word) >= WordParts::MINIMUM_LENGTH);
        if (!($configuration['highlightSword'] ?? false) || $words === [] || !$this->configuration->isEnabled()) {
            return;
        }

        $highlightedWord = !empty($configuration['highlightedWord_stdWrap'])
            ? (string)$pluginBase->getContentObjectRenderer()->stdWrap('\0', $configuration['highlightedWord_stdWrap'])
            : '<span class="hit">\0</span>';
        foreach (['title', 'teaser'] as $marker) {
            foreach ($words as $word) {
                $tempMarkerArray[$marker] = ContentUtility::replaceInText(
                    '/\B' . preg_quote(htmlspecialchars($word), '/') . '/iu',
                    $highlightedWord,
                    (string)($tempMarkerArray[$marker] ?? '')
                );
            }
        }
    }
}
