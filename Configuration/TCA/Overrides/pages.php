<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

defined('TYPO3') || die('Access denied.');

ExtensionManagementUtility::addTCAcolumns('pages', [
    RankingField::FACTOR => [
        'l10n_mode' => 'exclude',
        'label' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:pages.ranking',
        'description' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:pages.ranking.description',
        'config' => [
            'type' => 'number',
            'format' => 'decimal',
            'size' => 5,
            'nullable' => true,
            'range' => [
                'lower' => 0.1,
                'upper' => 10,
            ],
        ],
    ],
]);

ExtensionManagementUtility::addToAllTCAtypes('pages', RankingField::FACTOR, '', 'after:tx_kesearch_resultimage');
