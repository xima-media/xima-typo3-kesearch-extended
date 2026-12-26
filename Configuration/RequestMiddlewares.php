<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerMiddleware;
use Xima\XimaTypo3KesearchExtended\Api\SearchApiMiddleware;
use Xima\XimaTypo3KesearchExtended\Autocomplete\AutocompleteMiddleware;

return [
    'frontend' => [
        'xima/xima-typo3-kesearch-extended/autocomplete' => [
            'target' => AutocompleteMiddleware::class,
            'after' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
            'before' => [
                'typo3/cms-frontend/shortcut-and-mountpoint-redirect',
            ],
        ],
        'xima/xima-typo3-kesearch-extended/answer' => [
            'target' => AnswerMiddleware::class,
            'after' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
            'before' => [
                'typo3/cms-frontend/shortcut-and-mountpoint-redirect',
            ],
        ],
        'xima/xima-typo3-kesearch-extended/search-api' => [
            'target' => SearchApiMiddleware::class,
            'after' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
            'before' => [
                'typo3/cms-frontend/shortcut-and-mountpoint-redirect',
            ],
        ],
    ],
];
