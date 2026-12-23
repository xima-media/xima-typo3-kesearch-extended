<?php

declare(strict_types=1);

use Xima\XimaTypo3KesearchExtended\Hook\RankingHook;

defined('TYPO3') || die('Access denied.');

$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['registerAdditionalFields'][] = RankingHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['getQueryParts'][] = RankingHook::class;
