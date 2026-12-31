<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords;

use TYPO3\CMS\Backend\Template\Components\ComponentGroup;

/**
 * @internal
 */
final class OnlyOnFourteen
{
    public function group(): ComponentGroup
    {
        return new ComponentGroup('probe');
    }
}
