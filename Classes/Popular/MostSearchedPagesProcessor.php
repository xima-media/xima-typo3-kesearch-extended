<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Popular;

use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\DataProcessorInterface;

/**
 * Adds the pages of the content element "Most searched pages" as `pages`:
 * the editorial links first, then the most searched pages, see PageLinks.
 *
 * @internal
 */
final readonly class MostSearchedPagesProcessor implements DataProcessorInterface
{
    public const CONTENT_TYPE = 'ximatypo3kesearchextended_mostsearched';

    public function __construct(
        private MostSearchedPages $mostSearchedPages,
        private PageLinks $pageLinks,
    ) {
    }

    /**
     * @param array<mixed> $contentObjectConfiguration
     * @param array<mixed> $processorConfiguration
     * @param array<mixed> $processedData
     * @return array<mixed>
     */
    public function process(ContentObjectRenderer $cObj, array $contentObjectConfiguration, array $processorConfiguration, array $processedData): array
    {
        $processedData['pages'] = $this->pageLinks->build($cObj, $this->mostSearchedPages->find(...));

        return $processedData;
    }
}
