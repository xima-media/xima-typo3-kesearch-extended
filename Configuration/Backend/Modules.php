<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Backend\ZeroResults\ZeroResultsController;

return [
    ZeroResultsController::MODULE => [
        'parent' => 'web',
        'position' => ['after' => 'web_KeSearchBackendModule'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/web/kesearch-extended/zero-results',
        'iconIdentifier' => 'module-indexed_search',
        'labels' => 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_zero_results.xlf',
        'routes' => [
            '_default' => [
                'target' => ZeroResultsController::class . '::indexAction',
            ],
            'dismiss' => [
                'path' => '/dismiss',
                'target' => ZeroResultsController::class . '::dismissAction',
                'methods' => ['POST'],
            ],
        ],
    ],
];
