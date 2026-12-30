<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;

/**
 * @internal
 */
final readonly class SiteResult
{
    /**
     * @param list<Change> $changes
     * @param list<ConfigurationError> $errors
     * @param list<string> $warnings
     */
    public function __construct(
        public string $site,
        public array $changes = [],
        public array $errors = [],
        public array $warnings = [],
    ) {
    }

    /**
     * @return list<string>
     */
    public function describeChanges(): array
    {
        $descriptions = [];
        foreach ($this->changes as $change) {
            if ($change->action !== '') {
                $record = $change->recordUid > 0 && $change->table !== 'pages' ? ' (uid ' . $change->recordUid . ')' : '';
                $type = match ($change->table) {
                    FilterRecords::TABLE => 'filter ',
                    FilterRecords::OPTION_TABLE => 'option ',
                    IndexerDefinitions::TABLE => 'indexer configuration ',
                    'pages' => 'ranking of page ',
                    default => '',
                };
                $descriptions[] = $change->action . ': ' . $type . $change->identity() . $record;
            }
        }

        return $descriptions;
    }

    public function needsIndexing(): bool
    {
        return array_filter($this->changes, static fn (Change $change): bool => $change->affectsIndex) !== [];
    }
}
