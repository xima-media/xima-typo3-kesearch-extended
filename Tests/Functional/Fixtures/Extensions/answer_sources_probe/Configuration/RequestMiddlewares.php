<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\AnswerSourcesProbeMiddleware;

return [
    'frontend' => [
        'xima/answer-sources-probe' => [
            'target' => AnswerSourcesProbeMiddleware::class,
            'after' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
            'before' => [
                'typo3/cms-frontend/shortcut-and-mountpoint-redirect',
            ],
        ],
    ],
];
