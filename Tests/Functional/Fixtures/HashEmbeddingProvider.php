<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;

/**
 * Derives vectors from a hash of the text, so tests need no model.
 */
final class HashEmbeddingProvider implements EmbeddingProviderInterface
{
    /** @var list<string> */
    public array $embeddedTexts = [];

    /**
     * @param string $failingText texts containing it are refused
     */
    public function __construct(
        private readonly int $dimensions = 8,
        private readonly string $model = 'demo-model',
        private readonly string $failingText = '',
    ) {
    }

    public function embed(string $text): Embedding
    {
        return $this->embedBatch([$text])[0];
    }

    public function embedBatch(array $texts): array
    {
        return array_map(function (string $text): Embedding {
            if ($this->failingText !== '' && str_contains($text, $this->failingText)) {
                throw new EmbeddingFailedException('The provider refused the text.', 1798200090);
            }
            $this->embeddedTexts[] = $text;
            $bytes = hash('sha512', $text, true);
            $vector = [];
            for ($i = 0; $i < $this->dimensions; $i++) {
                $vector[] = ord($bytes[$i % 64]) / 255;
            }

            return new Embedding($vector, $this->model);
        }, $texts);
    }

    public function model(): string
    {
        return $this->model;
    }

    public function dimensions(): int
    {
        return $this->dimensions;
    }
}
