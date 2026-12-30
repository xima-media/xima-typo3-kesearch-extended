<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords;

/**
 * @internal
 */
enum ManagedStatus: string
{
    case Managed = 'managed';
    case OutOfSync = 'outOfSync';
    case FileRemoved = 'fileRemoved';
}
