<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Autocomplete;

/**
 * An indexed record a visitor can open directly from the search field.
 *
 * @internal
 */
final readonly class RecordSuggestion
{
    public function __construct(
        public string $title,
        public string $type,
        public string $url,
        public bool $pinned = false,
    ) {
    }
}
