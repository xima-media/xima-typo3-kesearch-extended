<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

/**
 * @internal
 */
enum AnswerRefusal: string
{
    case Disabled = 'disabled';
    case NoProvider = 'noProvider';
    case NoQuestion = 'noQuestion';
    case QuestionTooLong = 'questionTooLong';
    case LimitReached = 'limitReached';
    case NoSources = 'noSources';
    case Failed = 'failed';
}
