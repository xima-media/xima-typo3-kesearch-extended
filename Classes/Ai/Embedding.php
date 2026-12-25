<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

/**
 * Vectors are only comparable with vectors of the same model, so the model travels
 * with the numbers.
 */
final readonly class Embedding
{
    /**
     * @param list<float> $vector
     */
    public function __construct(
        public array $vector,
        public string $model,
    ) {
    }
}
