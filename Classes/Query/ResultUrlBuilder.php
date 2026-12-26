<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Psr\Http\Message\ServerRequestInterface;
use Tpwd\KeSearch\Lib\SearchHelper;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Builds the URL of an index record from the same link configuration as the
 * result list of ke_search.
 */
final readonly class ResultUrlBuilder
{
    /**
     * @param array<string, mixed> $row with type, targetpid, params, orig_uid, directory and title
     * @return string an absolute URL, empty if the record has no link
     */
    public function build(array $row, ServerRequestInterface $request): string
    {
        $linkConfiguration = SearchHelper::getResultLinkConfiguration($row);
        if ((string)($linkConfiguration['parameter'] ?? '') === '') {
            return '';
        }
        $linkConfiguration['forceAbsoluteUrl'] = true;

        $contentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($request);

        return $contentObjectRenderer->typoLink_URL($linkConfiguration);
    }
}
