<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

/**
 * @internal
 */
final readonly class UnavailableAnswerGenerator implements AnswerGeneratorInterface
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function generate(string $instruction, string $question, array $sources): iterable
    {
        throw new AnswerFailedException('Answers need the package b13/aim.', 1798230001);
    }
}
