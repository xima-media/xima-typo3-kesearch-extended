<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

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
                $record = $change->recordUid > 0 ? ' (uid ' . $change->recordUid . ')' : '';
                $descriptions[] = $change->action . ': ' . $change->identity . $record;
            }
        }

        return $descriptions;
    }
}
