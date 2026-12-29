<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

/**
 * Runs after a save has started, right before or right after it writes, for
 * what happens meanwhile in another process.
 */
final class OverlappingSaveHook
{
    public static ?\Closure $write = null;
    public static ?\Closure $beforeWrite = null;
    public static ?\Closure $afterWrite = null;

    public function processDatamap_preProcessFieldArray(): void
    {
        if (self::$write instanceof \Closure) {
            (self::$write)();
        }
    }

    public function processDatamap_postProcessFieldArray(): void
    {
        if (self::$beforeWrite instanceof \Closure) {
            (self::$beforeWrite)();
        }
    }

    public function processDatamap_afterDatabaseOperations(): void
    {
        if (self::$afterWrite instanceof \Closure) {
            (self::$afterWrite)();
        }
    }
}
