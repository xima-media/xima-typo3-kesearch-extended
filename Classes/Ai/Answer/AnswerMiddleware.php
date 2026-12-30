<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

/**
 * Answers a POST to any page URL of a site with the question in the field below,
 * after site, language, frontend user and TypoScript are resolved. Only POST is
 * answered, so prefetching and crawlers do not spend the budget.
 *
 * Refusals are JSON. Answers are Server-Sent Events, see AnswerEventStream; nginx
 * would hold them back without the X-Accel-Buffering header.
 *
 * @internal
 */
final readonly class AnswerMiddleware implements MiddlewareInterface
{
    public const PARAMETER = 'tx_ximatypo3kesearchextended_answer';

    public function __construct(
        private AnswerGuard $answerGuard,
        private AnswerSourceFinder $answerSourceFinder,
        private AnswerCache $answerCache,
        private AnswerGeneratorInterface $answerGenerator,
        private FeatureSettings $featureSettings,
        private LoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $body = $request->getParsedBody();
        $question = $request->getMethod() === 'POST' && is_array($body) ? ($body[self::PARAMETER] ?? null) : null;
        $site = $request->getAttribute('site');
        if (!is_string($question) || !$site instanceof Site) {
            return $handler->handle($request);
        }

        $refusal = $this->answerGuard->refusal($request, $question);
        if ($refusal === AnswerRefusal::Disabled) {
            return $handler->handle($request);
        }
        if ($refusal instanceof AnswerRefusal) {
            return $this->refuse($refusal);
        }

        $question = trim($question);
        $sources = $this->answerSourceFinder->find($question, $request);
        if ($sources === []) {
            return $this->refuse(AnswerRefusal::NoSources);
        }

        $instruction = $this->featureSettings->getAnswerPrompt($site);
        $cachedAnswer = $this->answerCache->get($request, $question, $instruction, $sources);
        $stream = $cachedAnswer === null
            ? new AnswerEventStream(
                $this->answerGenerator->generate($instruction, $question, $sources),
                $sources,
                fn (string $answer) => $this->answerCache->set($request, $question, $instruction, $sources, $answer),
                $this->logger,
            )
            : new AnswerEventStream([$cachedAnswer], $sources, static function (): void {}, $this->logger);

        return new Response($stream, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function refuse(AnswerRefusal $refusal): ResponseInterface
    {
        $status = match ($refusal) {
            AnswerRefusal::NoQuestion, AnswerRefusal::QuestionTooLong => 400,
            AnswerRefusal::LimitReached => 429,
            AnswerRefusal::NoProvider, AnswerRefusal::Failed => 503,
            AnswerRefusal::Disabled, AnswerRefusal::NoSources => 200,
        };

        return new JsonResponse(['refusal' => $refusal->value], $status, ['Cache-Control' => 'no-store']);
    }
}
