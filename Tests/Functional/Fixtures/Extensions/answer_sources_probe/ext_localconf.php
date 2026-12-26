<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\AnswerSourcesProbeMiddleware;

defined('TYPO3') || die('Access denied.');

$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = AnswerSourcesProbeMiddleware::PARAMETER;
