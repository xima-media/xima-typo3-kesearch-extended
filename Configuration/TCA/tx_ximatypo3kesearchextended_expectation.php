<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Pinned\PinnedRecordType;
use Xima\XimaTypo3KesearchExtended\Quality\Expectation;

defined('TYPO3') || die('Access denied.');

return [
    'ctrl' => [
        'title' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation',
        'label' => 'phrase',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'phrase',
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        'typeicon_classes' => [
            'default' => 'actions-check-circle',
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => 'phrase, record, absent, max_position, user_groups,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language, sys_language_uid, l10n_parent,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden',
        ],
    ],
    'columns' => [
        'phrase' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.phrase',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.phrase.description',
            'config' => [
                'type' => 'input',
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'record' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.record',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.record.description',
            'config' => [
                'type' => 'group',
                'allowed' => implode(',', PinnedRecordType::availableTables()),
                'size' => 1,
                'minitems' => 1,
                'maxitems' => 1,
            ],
        ],
        'absent' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.absent',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.absent.description',
            'onChange' => 'reload',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
            ],
        ],
        'max_position' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.max_position',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.max_position.description',
            'displayCond' => 'FIELD:absent:REQ:false',
            'config' => [
                'type' => 'number',
                'range' => [
                    'lower' => 1,
                ],
                'default' => Expectation::DEFAULT_MAX_POSITION,
            ],
        ],
        'user_groups' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.user_groups',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_expectation.user_groups.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectMultipleSideBySide',
                'foreign_table' => 'fe_groups',
                'size' => 5,
            ],
        ],
    ],
];
