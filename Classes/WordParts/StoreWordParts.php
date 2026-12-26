<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\WordParts;

use Tpwd\KeSearch\Event\ModifyFieldValuesBeforeStoringEvent;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Stores the word parts of every text the search matches. Keywords only count
 * where the site of the index row lets them find results, so a site without
 * the keywords boost does not find results by their keywords.
 *
 * Switched off, the column stays empty. Until the database schema has the
 * column, nothing is stored, so indexing keeps working.
 */
final readonly class StoreWordParts
{
    public function __construct(
        private WordPartsConfiguration $configuration,
        private IndexSchema $indexSchema,
        private FeatureSettings $featureSettings,
        private SiteFinder $siteFinder,
    ) {
    }

    public function __invoke(ModifyFieldValuesBeforeStoringEvent $event): void
    {
        if (!$this->indexSchema->hasWordPartsIndex()) {
            return;
        }

        $fieldValues = $event->getFieldValues();
        $fieldValues[WordParts::COLUMN] = $this->configuration->isEnabled() ? WordParts::build(...$this->matchedTexts($fieldValues)) : '';
        $event->setFieldValues($fieldValues);
    }

    /**
     * @param array<string, mixed> $fieldValues
     * @return list<string>
     */
    private function matchedTexts(array $fieldValues): array
    {
        $texts = [(string)($fieldValues['title'] ?? ''), (string)($fieldValues['content'] ?? ''), (string)($fieldValues['hidden_content'] ?? '')];
        if ($this->keywordsFindResults((int)($fieldValues['pid'] ?? 0))) {
            $texts[] = (string)($fieldValues[RankingField::KEYWORDS] ?? '');
        }

        return $texts;
    }

    private function keywordsFindResults(int $storagePid): bool
    {
        try {
            return $this->featureSettings->isBoostKeywordsEnabled($this->siteFinder->getSiteByPageId($storagePid));
        } catch (SiteNotFoundException) {
            return false;
        }
    }
}
