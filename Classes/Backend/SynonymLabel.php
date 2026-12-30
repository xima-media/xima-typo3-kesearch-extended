<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Names the origin of AI proposals in the title of a synonym group.
 *
 * @internal
 */
final class SynonymLabel
{
    private const LABEL = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.proposal_label';
    private const LABEL_WITHOUT_RESULTS = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.proposal_label.without_results';

    /**
     * @param array{table: string, row: array<string, mixed>, title?: string} $parameters
     */
    public function addOrigin(array &$parameters): void
    {
        $row = $parameters['row'];
        if (array_diff(['ai_model', 'terms', 'without_results'], array_keys($row)) !== []) {
            $row = BackendUtility::getRecordWSOL($parameters['table'], (int)($row['uid'] ?? 0)) ?? $row;
        }
        $title = trim((string)preg_replace('/\R+/u', ', ', (string)($row['terms'] ?? '')));
        $model = (string)($row['ai_model'] ?? '');
        $languageService = $GLOBALS['LANG'] ?? null;
        if ($model !== '' && $languageService instanceof LanguageService) {
            $label = (bool)($row['without_results'] ?? false) ? self::LABEL_WITHOUT_RESULTS : self::LABEL;
            $title .= ' [' . sprintf($languageService->sL($label), (string)($row['source_phrase'] ?? ''), $model) . ']';
        }
        $parameters['title'] = $title;
    }
}
