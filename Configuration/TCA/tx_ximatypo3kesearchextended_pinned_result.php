<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Pinned\PinnedRecordType;

defined('TYPO3') || die('Access denied.');

return [
    'ctrl' => [
        'title' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_pinned_result',
        'label' => 'phrases',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'phrases',
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'enablecolumns' => [
            'disabled' => 'hidden',
            'starttime' => 'starttime',
            'endtime' => 'endtime',
        ],
        'typeicon_classes' => [
            'default' => 'actions-thumbtack',
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => 'phrases, records,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language, sys_language_uid, l10n_parent,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden, --palette--;;access',
        ],
    ],
    'palettes' => [
        'access' => [
            'showitem' => 'starttime, endtime',
        ],
    ],
    'columns' => [
        'phrases' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_pinned_result.phrases',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_pinned_result.phrases.description',
            'config' => [
                'type' => 'text',
                'rows' => 4,
                'cols' => 40,
                'required' => true,
            ],
        ],
        'records' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_pinned_result.records',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_pinned_result.records.description',
            'config' => [
                'type' => 'group',
                'allowed' => implode(',', PinnedRecordType::availableTables()),
                'size' => 5,
                'minitems' => 1,
            ],
        ],
    ],
];
