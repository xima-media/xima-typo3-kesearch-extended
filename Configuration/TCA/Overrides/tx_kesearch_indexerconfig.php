<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

defined('TYPO3') || die('Access denied.');

ExtensionManagementUtility::addTCAcolumns('tx_kesearch_indexerconfig', [
    RankingField::FACTOR => [
        'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_kesearch_indexerconfig.ranking',
        'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_kesearch_indexerconfig.ranking.description',
        'config' => [
            'type' => 'number',
            'format' => 'decimal',
            'size' => 5,
            'default' => 1.0,
            'range' => [
                'lower' => 0.1,
                'upper' => 10,
            ],
        ],
    ],
    RankingField::APPLY_TO_FILES => [
        'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_kesearch_indexerconfig.ranking_files',
        'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_kesearch_indexerconfig.ranking_files.description',
        'displayCond' => 'FIELD:type:IN:page,tt_content,file',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
        ],
    ],
]);

$GLOBALS['TCA']['tx_kesearch_indexerconfig']['palettes']['ximaTypo3KesearchExtendedRanking'] = [
    'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:tx_kesearch_indexerconfig.palette.ranking',
    'showitem' => RankingField::FACTOR . ',' . RankingField::APPLY_TO_FILES,
];

ExtensionManagementUtility::addToAllTCAtypes(
    'tx_kesearch_indexerconfig',
    '--palette--;;ximaTypo3KesearchExtendedRanking',
    '',
    'after:type'
);
