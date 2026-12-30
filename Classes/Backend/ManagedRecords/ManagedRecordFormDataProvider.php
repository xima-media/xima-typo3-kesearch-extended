<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords;

use TYPO3\CMS\Backend\Form\FormDataProviderInterface;
use TYPO3\CMS\Core\Localization\LanguageService;
use Xima\XimaTypo3KesearchExtended\Ranking\FilePageRankings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Locks what a configuration file manages in the edit form.
 *
 * @internal
 */
final readonly class ManagedRecordFormDataProvider implements FormDataProviderInterface
{
    private const LABELS = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:';

    /**
     * The file does not manage which filter options a filter lists beyond its own.
     */
    private const EDITABLE = ['options'];

    public function __construct(
        private ManagedRecordStates $states,
        private FilePageRankings $pageRankings,
    ) {
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function addData(array $result): array
    {
        if ($result['command'] !== 'edit') {
            return $result;
        }
        if ($result['tableName'] === 'pages') {
            return $this->lockPageRanking($result);
        }
        $state = $this->states->find($result['tableName'], (int)$result['databaseRow']['uid']);
        if (!$state instanceof ManagedRecordState || $state->status === ManagedStatus::FileRemoved) {
            return $result;
        }

        $columns = $state->columns ?? array_keys($result['processedTca']['columns']);
        foreach (array_diff($columns, self::EDITABLE) as $column) {
            if (isset($result['processedTca']['columns'][$column])) {
                $result['processedTca']['columns'][$column]['config']['readOnly'] = true;
            }
        }
        // TYPO3 13.4 renders the first container, 14 the second one.
        foreach (['outerWrapContainer', 'formWrapContainer'] as $container) {
            $result['processedTca']['ctrl']['container'][$container]['fieldInformation'][ManagedRecordNotice::NODE_NAME] = [
                'renderType' => ManagedRecordNotice::NODE_NAME,
                'options' => ['state' => $state],
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function lockPageRanking(array $result): array
    {
        $row = $result['databaseRow'];
        // Factors belong to the live page of the default language.
        $translationOf = is_array($row['l10n_parent'] ?? 0) ? ($row['l10n_parent'][0] ?? 0) : ($row['l10n_parent'] ?? 0);
        $pageId = (int)$translationOf ?: (int)($row['t3ver_oid'] ?? 0) ?: (int)$row['uid'];
        $factor = $this->pageRankings->read()[$pageId] ?? null;
        if ($factor === null || !isset($result['processedTca']['columns'][RankingField::FACTOR])) {
            return $result;
        }
        $result['databaseRow'][RankingField::FACTOR] = $factor;
        $result['processedTca']['columns'][RankingField::FACTOR]['config']['readOnly'] = true;
        $result['processedTca']['columns'][RankingField::FACTOR]['description'] = sprintf($this->getLanguageService()->sL(self::LABELS . 'pages.ranking.file'), $factor);

        return $result;
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
