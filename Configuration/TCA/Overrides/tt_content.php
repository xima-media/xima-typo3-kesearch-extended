<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Xima\XimaTypo3KesearchExtended\Popular\MostSearchedPagesProcessor;
use Xima\XimaTypo3KesearchExtended\Popular\PageLinks;
use Xima\XimaTypo3KesearchExtended\Popular\RelatedPagesProcessor;

defined('TYPO3') || die('Access denied.');

$labels = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:';
$tabs = 'LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:';

ExtensionManagementUtility::addTCAcolumns('tt_content', [
    PageLinks::EDITORIAL_PAGES_FIELD => [
        'label' => $labels . 'tt_content.most_searched.pages',
        'description' => $labels . 'tt_content.most_searched.pages.description',
        'config' => [
            'type' => 'group',
            'allowed' => 'pages',
            'size' => 5,
            'maxitems' => PageLinks::MAX_PAGES,
        ],
    ],
    PageLinks::LIMIT_FIELD => [
        'label' => $labels . 'tt_content.most_searched.limit',
        'description' => $labels . 'tt_content.most_searched.limit.description',
        'config' => [
            'type' => 'number',
            'size' => 5,
            'default' => 5,
            'range' => [
                'lower' => 0,
                'upper' => PageLinks::MAX_PAGES,
            ],
        ],
    ],
]);

$pageLinksForm = '
    --div--;' . $tabs . 'general,
        --palette--;;general,
        header,
        ' . PageLinks::EDITORIAL_PAGES_FIELD . ',
        ' . PageLinks::LIMIT_FIELD . ',
    --div--;' . $tabs . 'language,
        --palette--;;language,
    --div--;' . $tabs . 'access,
        --palette--;;hidden,
        --palette--;;access,
';

ExtensionManagementUtility::addRecordType(
    [
        'label' => $labels . 'tt_content.CType.most_searched',
        'description' => $labels . 'tt_content.CType.most_searched.description',
        'value' => MostSearchedPagesProcessor::CONTENT_TYPE,
        'icon' => 'content-menu-pages',
        'group' => 'menu',
    ],
    $pageLinksForm,
);

ExtensionManagementUtility::addRecordType(
    [
        'label' => $labels . 'tt_content.CType.related',
        'description' => $labels . 'tt_content.CType.related.description',
        'value' => RelatedPagesProcessor::CONTENT_TYPE,
        'icon' => 'content-menu-related',
        'group' => 'menu',
    ],
    $pageLinksForm,
    [
        'columnsOverrides' => [
            PageLinks::LIMIT_FIELD => [
                'description' => $labels . 'tt_content.related.limit.description',
            ],
        ],
    ],
);
