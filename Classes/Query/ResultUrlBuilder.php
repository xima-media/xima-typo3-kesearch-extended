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
 *
 * @internal
 */
final readonly class ResultUrlBuilder
{
    /**
     * @param array<string, mixed> $row with type, targetpid, params, orig_uid, directory and title
     * @param ?int $languageId the language of the target page, the language of the request if null
     * @return string an absolute URL, empty if the record has no link
     */
    public function build(array $row, ServerRequestInterface $request, ?int $languageId = null): string
    {
        $linkConfiguration = SearchHelper::getResultLinkConfiguration($row);
        if ((string)($linkConfiguration['parameter'] ?? '') === '') {
            return '';
        }
        $linkConfiguration['forceAbsoluteUrl'] = true;
        if ($languageId !== null) {
            $linkConfiguration['language'] = $languageId;
        }

        $contentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($request);

        return $contentObjectRenderer->typoLink_URL($linkConfiguration);
    }
}
