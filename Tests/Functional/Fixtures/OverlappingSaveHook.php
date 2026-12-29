<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

/**
 * Runs after a save has started and before it writes, for what another editor
 * does meanwhile.
 */
final class OverlappingSaveHook
{
    public static ?\Closure $write = null;

    public function processDatamap_preProcessFieldArray(): void
    {
        if (self::$write instanceof \Closure) {
            (self::$write)();
        }
    }
}
