<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorRequestLimiter;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

/**
 * Decides whether a question may be answered. The limits are checked last because
 * checking counts the request.
 *
 * @internal
 */
final readonly class AnswerGuard
{
    public function __construct(
        private FeatureSettings $featureSettings,
        private AnswerGeneratorInterface $answerGenerator,
        private VisitorRequestLimiter $answerRequestLimiter,
    ) {
    }

    public function refusal(ServerRequestInterface $request, string $question): ?AnswerRefusal
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !$this->featureSettings->isAnswerEnabled($site)) {
            return AnswerRefusal::Disabled;
        }
        if (!$this->answerGenerator->isAvailable()) {
            return AnswerRefusal::NoProvider;
        }

        $question = trim($question);
        if ($question === '') {
            return AnswerRefusal::NoQuestion;
        }
        if (mb_strlen($question) > $this->featureSettings->getAnswerMaxQuestionLength($site)) {
            return AnswerRefusal::QuestionTooLong;
        }

        return $this->answerRequestLimiter->accept($request) ? null : AnswerRefusal::LimitReached;
    }
}
