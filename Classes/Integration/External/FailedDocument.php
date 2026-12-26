<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External;

/**
 * A document of an external source that could not be read this time, for
 * example after a timeout. Its row from an earlier run is kept.
 */
final readonly class FailedDocument
{
    /**
     * @param string $id the id the document has when it is read
     */
    public function __construct(
        public string $id,
        public string $reason,
    ) {
    }
}
