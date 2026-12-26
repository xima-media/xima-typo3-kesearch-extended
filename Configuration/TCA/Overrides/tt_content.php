<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Xima\XimaTypo3KesearchExtended\Popular\MostSearchedPages;
use Xima\XimaTypo3KesearchExtended\Popular\MostSearchedPagesProcessor;

defined('TYPO3') || die('Access denied.');

$labels = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:';
$tabs = 'LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:';

ExtensionManagementUtility::addTCAcolumns('tt_content', [
    MostSearchedPagesProcessor::EDITORIAL_PAGES_FIELD => [
        'label' => $labels . 'tt_content.most_searched.pages',
        'description' => $labels . 'tt_content.most_searched.pages.description',
        'config' => [
            'type' => 'group',
            'allowed' => 'pages',
            'size' => 5,
            'maxitems' => MostSearchedPages::MAX_PAGES,
        ],
    ],
    MostSearchedPagesProcessor::LIMIT_FIELD => [
        'label' => $labels . 'tt_content.most_searched.limit',
        'description' => $labels . 'tt_content.most_searched.limit.description',
        'config' => [
            'type' => 'number',
            'size' => 5,
            'default' => 5,
            'range' => [
                'lower' => 1,
                'upper' => MostSearchedPages::MAX_PAGES,
            ],
        ],
    ],
]);

ExtensionManagementUtility::addRecordType(
    [
        'label' => $labels . 'tt_content.CType.most_searched',
        'description' => $labels . 'tt_content.CType.most_searched.description',
        'value' => MostSearchedPagesProcessor::CONTENT_TYPE,
        'icon' => 'content-menu-pages',
        'group' => 'menu',
    ],
    '
        --div--;' . $tabs . 'general,
            --palette--;;general,
            header,
            ' . MostSearchedPagesProcessor::EDITORIAL_PAGES_FIELD . ',
            ' . MostSearchedPagesProcessor::LIMIT_FIELD . ',
        --div--;' . $tabs . 'language,
            --palette--;;language,
        --div--;' . $tabs . 'access,
            --palette--;;hidden,
            --palette--;;access,
    ',
);
