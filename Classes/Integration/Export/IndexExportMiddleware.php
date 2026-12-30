<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\Export;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Query\GlobalRequest;

/**
 * Answers a request with the parameter below and a bearer token of the site
 * with a page of its index export. The tokens are read from the environment
 * variable named in the site settings, one per consumer, so a single one can
 * be revoked.
 *
 * @internal
 */
final readonly class IndexExportMiddleware implements MiddlewareInterface
{
    public const PARAMETER = 'tx_ximatypo3kesearchextended_export';

    public function __construct(
        private FeatureSettings $featureSettings,
        private IndexExport $indexExport,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $parameters = $request->getQueryParams()[self::PARAMETER] ?? null;
        $site = $request->getAttribute('site');
        if ($parameters === null || $request->getMethod() !== 'GET' || !$site instanceof Site || !$this->featureSettings->isExportEnabled($site)) {
            return $handler->handle($request);
        }

        $headers = ['Cache-Control' => 'no-store'];
        if (!$this->hasValidToken($request, $site)) {
            return new JsonResponse(['error' => 'A valid bearer token is required.'], 401, $headers + ['WWW-Authenticate' => 'Bearer']);
        }
        $after = is_array($parameters) && is_numeric($parameters['after'] ?? null) ? max(0, (int)$parameters['after']) : 0;
        $page = GlobalRequest::run($request, fn (): ?array => $this->indexExport->export($site, $after, $request));
        if ($page === null) {
            return new JsonResponse(['error' => 'The index is being updated, try again later.'], 503, $headers + ['Retry-After' => '300']);
        }

        return new JsonResponse($page, 200, $headers);
    }

    private function hasValidToken(ServerRequestInterface $request, Site $site): bool
    {
        if (preg_match('/^Bearer\s+(\S+)$/i', $request->getHeaderLine('Authorization'), $matches) !== 1) {
            return false;
        }
        $variable = $this->featureSettings->getExportTokenEnv($site);
        $tokens = $variable === '' ? [] : GeneralUtility::trimExplode(',', (string)getenv($variable), true);
        foreach ($tokens as $token) {
            if (hash_equals($token, $matches[1])) {
                return true;
            }
        }

        return false;
    }
}
