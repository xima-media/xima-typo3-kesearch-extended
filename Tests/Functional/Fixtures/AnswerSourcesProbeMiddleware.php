<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerSource;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerSourceFinder;

/**
 * Returns the answer sources for the question in the parameter below, found in a
 * real frontend request with its user groups, language and clock.
 */
final readonly class AnswerSourcesProbeMiddleware implements MiddlewareInterface
{
    public const PARAMETER = 'answer_sources_probe';

    public function __construct(
        private AnswerSourceFinder $answerSourceFinder,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $question = $request->getQueryParams()[self::PARAMETER] ?? null;
        if (!is_string($question)) {
            return $handler->handle($request);
        }

        return new JsonResponse(array_map(
            static fn (AnswerSource $source): array => ['title' => $source->title, 'url' => $source->url, 'content' => $source->content],
            $this->answerSourceFinder->find($question, $request),
        ));
    }
}
