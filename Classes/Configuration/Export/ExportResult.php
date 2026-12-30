<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

/**
 * @internal
 */
final readonly class ExportResult
{
    /**
     * @param list<string> $files written files
     * @param list<string> $warnings
     * @param list<string> $errors nothing is written if there is one
     */
    public function __construct(
        public array $files = [],
        public array $warnings = [],
        public array $errors = [],
    ) {
    }
}
