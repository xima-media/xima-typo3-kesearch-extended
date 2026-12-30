<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

/**
 * A text the visitor may see, which an answer may quote and link.
 *
 * @internal
 */
final readonly class AnswerSource
{
    public function __construct(
        public string $title,
        public string $url,
        public string $content,
    ) {
    }
}
