<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

/**
 * Writes the records of one section that no file owns yet.
 *
 * @internal
 */
interface RecordExporter
{
    /**
     * @return array<mixed> content of the section, empty if there is nothing to write
     */
    public function export(ExportContext $context): array;
}
