<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Indexing\IndexSchema;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;
use Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface;

/**
 * Lowers the score of results with their age: by half per half-life, down to
 * the minimum of their index type. Results with a future date or without a
 * date keep their score.
 *
 * @internal
 */
final class FreshnessModifier implements ScoreModifierInterface
{
    private const SECONDS_PER_DAY = 86400;

    /**
     * @var array<string, true>
     */
    private array $loggedEntries = [];

    public function __construct(
        private readonly FeatureSettings $featureSettings,
        private readonly IndexSchema $indexSchema,
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function modifyScore(string $scoreExpression, string $searchwordQuoted): string
    {
        $rules = $this->findRules();
        if ($rules === []) {
            return $scoreExpression;
        }

        $cases = implode(' ', array_map($this->caseFor(...), $rules));

        return '(' . $scoreExpression . ') * (CASE ' . $cases . ' ELSE 1 END)';
    }

    public static function getDefaultPriority(): int
    {
        return 50;
    }

    /**
     * @return list<FreshnessRule> rules for a subtype first, because the first match counts
     */
    private function findRules(): array
    {
        $rules = [];
        foreach ($this->featureSettings->getFreshnessTypes() as $entry) {
            $rule = FreshnessRule::fromSetting($entry);
            if (!$rule instanceof FreshnessRule || !$this->indexSchema->hasIntegerColumn($rule->dateColumn)) {
                $this->logSkippedEntry($entry);
                continue;
            }
            $rules[] = $rule;
        }
        usort($rules, static fn (FreshnessRule $a, FreshnessRule $b): int => $b->isForSubtype() <=> $a->isForSubtype());

        return $rules;
    }

    private function caseFor(FreshnessRule $rule): string
    {
        $connection = $this->connectionPool->getConnectionForTable(IndexSearch::TABLE);
        $type = IndexSearch::TABLE . '.type';

        return sprintf(
            'WHEN %1$s = %2$s THEN IF(%3$s <> 0, GREATEST(%4$s, POW(0.5, GREATEST(0, %5$d - CAST(%3$s AS SIGNED)) / %6$d)), 1)',
            $rule->isForSubtype() ? $type : 'SUBSTRING_INDEX(' . $type . ", ':', 1)",
            $connection->quote($rule->type),
            IndexSearch::TABLE . '.' . $connection->quoteSingleIdentifier($rule->dateColumn),
            $rule->minimum,
            (int)$this->context->getPropertyFromAspect('date', 'timestamp'),
            $rule->halfLifeInDays * self::SECONDS_PER_DAY,
        );
    }

    private function logSkippedEntry(string $entry): void
    {
        if (isset($this->loggedEntries[$entry])) {
            return;
        }
        $this->loggedEntries[$entry] = true;
        $this->logger->warning(
            'The entry "{entry}" of the site setting {setting} is skipped: it has an unknown format or date column.',
            ['entry' => $entry, 'setting' => FeatureSettings::FRESHNESS_TYPES],
        );
    }
}
