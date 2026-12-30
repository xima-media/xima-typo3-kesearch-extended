<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Api;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Page\PageInformation;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Query\GlobalRequest;

/**
 * Answers the page of a ke_search plugin with the parameter below with its
 * search results as JSON, after the access to the page, its language and the
 * frontend user are resolved.
 *
 * @internal
 */
final readonly class SearchApiMiddleware implements MiddlewareInterface
{
    public const PARAMETER = 'tx_ximatypo3kesearchextended_search';

    public function __construct(
        private FeatureSettings $featureSettings,
        private SearchPluginFinder $searchPluginFinder,
        private SearchApi $searchApi,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $parameters = $request->getQueryParams()[self::PARAMETER] ?? null;
        $site = $request->getAttribute('site');
        $pageInformation = $request->getAttribute('frontend.page.information');
        if ($parameters === null || $request->getMethod() !== 'GET' || !$site instanceof Site || !$pageInformation instanceof PageInformation || !$this->featureSettings->isSearchApiEnabled($site)) {
            return $handler->handle($request);
        }

        $parameters = is_array($parameters) ? $parameters : [];
        $headers = ['Cache-Control' => 'no-store'];
        $plugin = $this->searchPluginFinder->find($pageInformation->getId(), $request);
        if (!$plugin instanceof SearchPlugin) {
            return new JsonResponse(['error' => 'This page has no search.'], 404, $headers);
        }

        if (is_string($parameters['sword'] ?? null) && !mb_check_encoding($parameters['sword'], 'UTF-8')) {
            return new JsonResponse(['error' => 'The search word is not valid UTF-8.'], 400, $headers);
        }

        return new JsonResponse(
            GlobalRequest::run($request, fn (): array => $this->searchApi->search($plugin, $parameters, $request)),
            200,
            $headers,
        );
    }
}
