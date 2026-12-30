<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Aim;

use B13\Aim\Response\EmbeddingResponse;

/**
 * B13\Aim\Ai is final; this seam keeps the checks in AimEmbeddingProvider unit-testable.
 *
 * @internal
 */
interface AimClientInterface
{
    /**
     * @param list<string> $texts
     */
    public function embed(array $texts, int $dimensions, string $model, string $provider): EmbeddingResponse;
}
