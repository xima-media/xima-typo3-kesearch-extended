<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\EventListener;

use Psr\Log\LoggerInterface;
use Tpwd\KeSearch\Event\MatchColumnsEvent;
use Tpwd\KeSearch\Lib\Db;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;

/**
 * Lets a search also find results by their keywords alone.
 *
 * MySQL needs a FULLTEXT index on exactly the matched columns. This extension
 * only ships one for the default columns of ke_search plus the keywords, so
 * columns changed by someone else stay as they are.
 */
final class AddKeywordsToMatchColumns
{
    private bool $hasLoggedUnknownColumns = false;

    public function __construct(
        private readonly FeatureSettings $featureSettings,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(MatchColumnsEvent $event): void
    {
        if (!$this->featureSettings->isBoostKeywordsEnabled()) {
            return;
        }

        if ($event->getMatchColumns() !== Db::DEFAULT_MATCH_COLUMS) {
            $this->logUnknownColumns($event->getMatchColumns());

            return;
        }

        $event->setMatchColumns(Db::DEFAULT_MATCH_COLUMS . ',' . RankingField::KEYWORDS);
    }

    private function logUnknownColumns(string $matchColumns): void
    {
        if ($this->hasLoggedUnknownColumns) {
            return;
        }
        $this->hasLoggedUnknownColumns = true;
        $this->logger->warning(
            'The ke_search match columns "{columns}" are unknown, keywords only boost results but do not find them.',
            ['columns' => $matchColumns]
        );
    }
}
