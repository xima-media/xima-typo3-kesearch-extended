<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

/**
 * Vectors are only comparable with vectors of the same model, so the model travels
 * with the numbers.
 *
 * @internal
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

    /**
     * The text form of MariaDB's VEC_FromText().
     */
    public function toVectorText(): string
    {
        return json_encode($this->vector, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
