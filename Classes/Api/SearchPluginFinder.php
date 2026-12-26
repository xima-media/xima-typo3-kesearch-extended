<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Api;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Finds the first ke_search plugin on a page that the visitor may see, in the
 * language of the request, and reads its configuration like the plugin does: a
 * result list that loads the configuration of a search box gets it from there,
 * including the starting points, and empty values keep the defaults.
 */
final readonly class SearchPluginFinder
{
    private const PLUGIN_TYPES = ['ke_search_pi1', 'ke_search_pi2', 'ke_search_pi3'];

    /**
     * The values ke_search falls back to when a plugin has none.
     */
    private const DEFAULTS = [
        'resultsPerPage' => 10,
        'resultLinkTarget' => '',
        'resultLinkTargetFiles' => '_blank',
        'sortByAdmin' => 'score desc',
        'sortWithoutSearchword' => 'sortdate desc',
        'checkFilterCondition' => 'multi',
        'previewMode' => '',
    ];

    public function find(int $pageId, ServerRequestInterface $request): ?SearchPlugin
    {
        $contentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($request);
        $plugin = $contentObjectRenderer->getRecords('tt_content', [
            'pidInList' => (string)$pageId,
            'where' => '{#CType} IN (\'' . implode('\',\'', self::PLUGIN_TYPES) . '\')',
            'orderBy' => 'sorting',
            'max' => 1,
        ])[0] ?? null;
        if ($plugin === null) {
            return null;
        }

        $configuration = $this->formValues((string)$plugin['pi_flexform']);
        $searchBoxUid = (int)($configuration['loadFlexformsFromOtherCE'] ?? 0);
        if ($searchBoxUid > 0) {
            $plugin = GeneralUtility::makeInstance(PageRepository::class)->checkRecord('tt_content', $searchBoxUid);
            if ($plugin === null) {
                return null;
            }
            $configuration = array_merge($configuration, $this->formValues((string)$plugin['pi_flexform']));
        }

        $startingPoints = GeneralUtility::makeInstance(PageRepository::class)->getPageIdsRecursive(
            GeneralUtility::intExplode(',', (string)$plugin['pages'], true),
            (int)$plugin['recursive'],
        );
        if ($startingPoints === []) {
            return null;
        }

        return new SearchPlugin(
            array_merge(self::DEFAULTS, array_filter($configuration, static fn (mixed $value): bool => !empty($value))),
            implode(',', $startingPoints),
        );
    }

    /**
     * @return array<string, mixed> values by field name, from all sheets
     */
    private function formValues(string $flexForm): array
    {
        $data = GeneralUtility::xml2array($flexForm);
        $values = [];
        foreach (is_array($data) && is_array($data['data'] ?? null) ? $data['data'] : [] as $sheet) {
            foreach (is_array($sheet['lDEF'] ?? null) ? $sheet['lDEF'] : [] as $field => $value) {
                $values[(string)$field] = is_array($value) ? ($value['vDEF'] ?? '') : '';
            }
        }

        return $values;
    }
}
