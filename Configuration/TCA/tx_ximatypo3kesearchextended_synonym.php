<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Backend\SynonymLabel;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;

defined('TYPO3') || die('Access denied.');

return [
    'ctrl' => [
        'title' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym',
        'label' => 'terms',
        'label_userFunc' => SynonymLabel::class . '->addOrigin',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'terms',
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        'typeicon_classes' => [
            'default' => 'actions-search',
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => 'terms, mode,
                --div--;LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.tab.proposal, source_phrase, without_results, ai_model,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language, sys_language_uid, l10n_parent,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden',
        ],
    ],
    'columns' => [
        'terms' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.terms',
            'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.terms.description',
            'config' => [
                'type' => 'text',
                'rows' => 6,
                'cols' => 40,
                'required' => true,
            ],
        ],
        'mode' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.mode',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    [
                        'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.mode.equivalent',
                        'value' => SynonymGroup::MODE_EQUIVALENT,
                    ],
                    [
                        'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.mode.one_way',
                        'value' => SynonymGroup::MODE_ONE_WAY,
                    ],
                ],
                'default' => SynonymGroup::MODE_EQUIVALENT,
            ],
        ],
        'source_phrase' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.source_phrase',
            'displayCond' => 'FIELD:ai_model:REQ:true',
            'config' => [
                'type' => 'input',
                'readOnly' => true,
            ],
        ],
        'without_results' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.without_results',
            'displayCond' => 'FIELD:without_results:REQ:true',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'readOnly' => true,
            ],
        ],
        'ai_model' => [
            'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_ximatypo3kesearchextended_synonym.ai_model',
            'displayCond' => 'FIELD:ai_model:REQ:true',
            'config' => [
                'type' => 'input',
                'readOnly' => true,
            ],
        ],
    ],
];
