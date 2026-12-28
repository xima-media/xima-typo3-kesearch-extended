<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\EventListener;

use Tpwd\KeSearch\Event\ModifyFieldValuesBeforeStoringEvent;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;
use Xima\XimaTypo3KesearchExtended\Ranking\FilePageRankings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Stores the ranking factor on each index row, because the row does not
 * reference the indexer configuration or page tree it came from.
 *
 * Rows of indexers that work on the page tree take the factor of the nearest
 * page in their rootline that sets one, falling back to the indexer
 * configuration. On one page, a configuration file wins over the page field.
 * Files stay neutral unless the configuration applies the factor to them.
 */
final readonly class StoreRankingFactor
{
    private const PAGE_TREE_INDEXER_TYPES = ['page', 'tt_content'];

    public function __construct(
        private FilePageRankings $filePageRankings,
    ) {
    }

    public function __invoke(ModifyFieldValuesBeforeStoringEvent $event): void
    {
        $indexerConfig = $event->getIndexerConfig();
        $fieldValues = $event->getFieldValues();

        $fieldValues[RankingField::FACTOR] = $this->getFactor($indexerConfig, $fieldValues);
        $event->setFieldValues($fieldValues);
    }

    /**
     * @param array<string, mixed> $indexerConfig
     * @param array<string, mixed> $fieldValues
     */
    private function getFactor(array $indexerConfig, array $fieldValues): string
    {
        $isFile = str_starts_with((string)($fieldValues['type'] ?? ''), 'file');
        if ($isFile && !(bool)($indexerConfig[RankingField::APPLY_TO_FILES] ?? false)) {
            return RankingField::NEUTRAL;
        }

        $configFactor = (string)($indexerConfig[RankingField::FACTOR] ?? RankingField::NEUTRAL);
        if (!in_array($indexerConfig['type'] ?? '', self::PAGE_TREE_INDEXER_TYPES, true)) {
            return $configFactor;
        }

        return $this->getPageFactor((int)($fieldValues['targetpid'] ?? 0)) ?? $configFactor;
    }

    private function getPageFactor(int $pageUid): ?string
    {
        if ($pageUid === 0) {
            return null;
        }

        try {
            $rootline = GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get();
        } catch (\Throwable) {
            return null;
        }

        $fileFactors = $this->filePageRankings->findByPageIds(array_map(intval(...), array_column($rootline, 'uid')));
        // RootlineUtility::get() krsorts the rootline, so it iterates page first.
        foreach ($rootline as $page) {
            $factor = $fileFactors[(int)$page['uid']] ?? $page[RankingField::FACTOR] ?? null;
            if ($factor !== null) {
                return (string)$factor;
            }
        }

        return null;
    }
}
