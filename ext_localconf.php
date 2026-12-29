<?php

declare(strict_types=1);

use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseEditRow;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaColumnsRemoveUnused;
use TYPO3\CMS\Core\Cache\Backend\FileBackend;
use Xima\XimaTypo3KesearchExtended\Ai\Index\VectorTypeDriverMiddleware;
use Xima\XimaTypo3KesearchExtended\Api\SearchApiMiddleware;
use Xima\XimaTypo3KesearchExtended\Autocomplete\AutocompleteMiddleware;
use Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords\ManagedRecordFormDataProvider;
use Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords\ManagedRecordNotice;
use Xima\XimaTypo3KesearchExtended\Backend\ZeroResults\KeywordPrefill;
use Xima\XimaTypo3KesearchExtended\Hook\PageProtectionHook;
use Xima\XimaTypo3KesearchExtended\Hook\RankingHook;
use Xima\XimaTypo3KesearchExtended\Indexing\FollowPageProtection;
use Xima\XimaTypo3KesearchExtended\Integration\Export\IndexExportMiddleware;
use Xima\XimaTypo3KesearchExtended\Integration\External\ExternalSourceIndexerHook;
use Xima\XimaTypo3KesearchExtended\Pinned\MarkPinnedResults;
use Xima\XimaTypo3KesearchExtended\Query\SearchQueryHook;
use Xima\XimaTypo3KesearchExtended\SearchWord\SearchWordHook;
use Xima\XimaTypo3KesearchExtended\Suggestion\SpellingSuggestionHook;
use Xima\XimaTypo3KesearchExtended\WordParts\HighlightWordParts;
use Xima\XimaTypo3KesearchExtended\WordParts\WordPartsFieldHook;

defined('TYPO3') || die('Access denied.');

$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['registerAdditionalFields'][] = RankingHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['registerAdditionalFields'][] = WordPartsFieldHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['registerAdditionalFields'][] = FollowPageProtection::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['additionalResultMarker'][] = HighlightWordParts::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['additionalResultMarker'][] = MarkPinnedResults::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['getQueryParts'][] = SearchQueryHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['modifySearchWords'][] = SearchWordHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['modifySearchWordsInSearchExecutionContext'][] = SearchWordHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['noResultsHandler'][] = SpellingSuggestionHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['customIndexer'][] = ExternalSourceIndexerHook::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['cleanup'][] = FollowPageProtection::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = PageProtectionHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = PageProtectionHook::class;
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = AutocompleteMiddleware::PARAMETER;
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = '^' . SearchApiMiddleware::PARAMETER;
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = '^' . IndexExportMiddleware::PARAMETER;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][KeywordPrefill::class] = [
    'depends' => [DatabaseEditRow::class],
];
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][ManagedRecordFormDataProvider::class] = [
    'depends' => [TcaColumnsRemoveUnused::class],
];
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1798471200] = [
    'nodeName' => ManagedRecordNotice::NODE_NAME,
    'priority' => 40,
    'class' => ManagedRecordNotice::class,
];
$GLOBALS['TYPO3_CONF_VARS']['DB']['globalDriverMiddlewares']['xima/kesearch-extended-vector-type'] = [
    'target' => VectorTypeDriverMiddleware::class,
    'after' => ['typo3/core/custom-platform-driver-middleware', 'typo3/core/custom-pdo-driver-result-middleware'],
];
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['xima_typo3_kesearch_extended_answer'] ??= [
    'groups' => ['pages'],
    'options' => ['defaultLifetime' => 3600],
];
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['xima_typo3_kesearch_extended_most_searched'] ??= [
    'groups' => ['pages'],
];
// A file cache works before the database schema is updated.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['xima_typo3_kesearch_extended_configuration'] ??= [
    'backend' => FileBackend::class,
    'groups' => ['system'],
];
