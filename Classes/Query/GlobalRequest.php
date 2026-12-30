<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Query;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The features of this extension read the site settings from the global
 * request, which the frontend sets only after all middlewares. Searches run
 * from a middleware make their request the global one meanwhile.
 *
 * @internal
 */
final class GlobalRequest
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function run(ServerRequestInterface $request, callable $callback): mixed
    {
        $globalRequest = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $GLOBALS['TYPO3_REQUEST'] = $request;
        try {
            return $callback();
        } finally {
            if ($globalRequest === null) {
                unset($GLOBALS['TYPO3_REQUEST']);
            } else {
                $GLOBALS['TYPO3_REQUEST'] = $globalRequest;
            }
        }
    }
}
