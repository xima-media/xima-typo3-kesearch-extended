<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External;

/**
 * The line of a source in the indexing report of ke_search and the errors
 * listed below it and in the notification mail.
 *
 * @internal
 */
final readonly class ExternalSourceReport
{
    /**
     * @param list<string> $errors
     */
    public function __construct(
        public string $message,
        public array $errors,
    ) {
    }
}
