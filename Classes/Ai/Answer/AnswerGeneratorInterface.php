<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

/**
 * @internal
 */
interface AnswerGeneratorInterface
{
    /**
     * False unless AiM is installed and a provider was chosen for answers.
     */
    public function isAvailable(): bool;

    /**
     * Yields the raw text of the model; pass it through AnswerTextFilter before
     * it reaches a visitor.
     *
     * @param list<AnswerSource> $sources
     * @return iterable<string>
     * @throws AnswerFailedException also while iterating
     */
    public function generate(string $instruction, string $question, array $sources): iterable;
}
