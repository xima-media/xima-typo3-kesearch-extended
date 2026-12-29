<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

/**
 * Runs after a save has started or right before it writes, for what happens
 * meanwhile in another process.
 */
final class OverlappingSaveHook
{
    public static ?\Closure $write = null;
    public static ?\Closure $beforeWrite = null;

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
}
