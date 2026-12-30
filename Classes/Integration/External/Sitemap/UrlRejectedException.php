<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External\Sitemap;

/**
 * A URL that is not indexed, like after HTTP 404 or a redirect to another host.
 *
 * @internal
 */
final class UrlRejectedException extends \RuntimeException
{
}
