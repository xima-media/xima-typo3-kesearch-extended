<?php

/** @var string $_EXTKEY */
$EM_CONF[$_EXTKEY] = [
    'title' => 'ke_search extended',
    'description' => 'Extends ke_search with weighted ranking per page and indexer configuration and with translated filters in free mode languages.',
    'category' => 'plugin',
    'author' => 'Maik Schneider',
    'author_email' => 'maik.schneider@xima.de',
    'author_company' => 'XIMA MEDIA GmbH',
    'state' => 'beta',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '13.4.0-14.3.99',
            'ke_search' => '7.5.0-7.99.99',
        ],
        'conflicts' => [
            'ke_search_premium' => '',
        ],
        'suggests' => [],
    ],
];
