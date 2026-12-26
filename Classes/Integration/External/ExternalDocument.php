<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External;

/**
 * A document of an external source, normalized by its adapter.
 */
final readonly class ExternalDocument
{
    /**
     * @param string $id stable within the source across runs and unique in it, also across languages
     * @param ?string $locale like "de-DE", null for a document of all languages
     */
    public function __construct(
        public string $id,
        public string $url,
        public string $title,
        public string $content,
        public string $abstract = '',
        public ?string $locale = null,
        public int $sortdate = 0,
        public int $starttime = 0,
        public int $endtime = 0,
    ) {
    }
}
