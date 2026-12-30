<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Index;

/**
 * @internal
 */
final class SynchronisationResult
{
    public int $embedded = 0;
    public int $unchanged = 0;
    public int $chunks = 0;
    public int $removed = 0;
    public bool $aborted = false;

    /**
     * @var array<int, string> error message by index uid
     */
    public array $failures = [];
}
