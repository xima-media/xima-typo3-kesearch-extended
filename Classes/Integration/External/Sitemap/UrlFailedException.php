<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External\Sitemap;

/**
 * A URL that may succeed on the next run, like after a timeout or HTTP 503.
 *
 * @internal
 */
final class UrlFailedException extends \RuntimeException
{
}
