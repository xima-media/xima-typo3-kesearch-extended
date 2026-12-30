<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

/**
 * Everything outside Classes/Ai/Aim depends on this interface only, so the extension
 * works without b13/aim and an AiM API change touches one implementation.
 *
 * @internal
 */
interface EmbeddingProviderInterface
{
    /**
     * @throws EmbeddingFailedException
     */
    public function embed(string $text): Embedding;

    /**
     * @param list<string> $texts
     * @return list<Embedding> in the order of $texts
     * @throws EmbeddingFailedException
     */
    public function embedBatch(array $texts): array;

    public function model(): string;

    public function dimensions(): int;
}
