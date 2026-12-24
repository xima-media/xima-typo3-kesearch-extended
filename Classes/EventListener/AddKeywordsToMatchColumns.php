<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\EventListener;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Event\MatchColumnsEvent;
use Tpwd\KeSearch\Lib\Db;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\KeywordsSchema;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Lets a search also find results by their keywords alone.
 *
 * MySQL needs a FULLTEXT index on exactly the matched columns. This extension
 * only ships one for the default columns of ke_search plus the keywords, so
 * columns changed by someone else stay as they are. Without that index the
 * whole search would fail, so the columns also stay as they are until the
 * database schema has been updated.
 */
final class AddKeywordsToMatchColumns
{
    private bool $hasLoggedWarning = false;

    public function __construct(
        private readonly FeatureSettings $featureSettings,
        private readonly KeywordsSchema $keywordsSchema,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(MatchColumnsEvent $event): void
    {
        if (!$this->featureSettings->isBoostKeywordsEnabled()) {
            return;
        }

        if ($event->getMatchColumns() !== Db::DEFAULT_MATCH_COLUMS) {
            $this->logWarningOnce(
                'The ke_search match columns "{columns}" are unknown, keywords only boost results but do not find them.',
                ['columns' => $event->getMatchColumns()]
            );

            return;
        }

        if (!$this->keywordsSchema->hasCombinedIndex()) {
            $this->logWarningOnce(
                'The FULLTEXT index "{index}" is missing, keywords only boost results but do not find them. Update the database schema.',
                ['index' => KeywordsSchema::COMBINED_INDEX]
            );

            return;
        }

        $event->setMatchColumns(Db::DEFAULT_MATCH_COLUMS . ',' . RankingField::KEYWORDS);
    }

    /**
     * @param array<string, string> $context
     */
    private function logWarningOnce(string $message, array $context): void
    {
        if ($this->hasLoggedWarning) {
            return;
        }
        $this->hasLoggedWarning = true;
        $this->logger->warning($message, $context);
    }
}
