<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Index;

/**
 * Embedding models read a limited context, and long records such as PDFs exceed it by
 * far, so a record becomes several chunks. Each chunk starts with the title, because a
 * passage from the middle of a document says nothing about what it belongs to. Cuts
 * prefer paragraph, sentence and word boundaries, and chunks overlap so a passage on a
 * boundary is complete in one of them.
 *
 * @internal
 */
final readonly class ContentChunker
{
    /**
     * About 450 tokens, well within the context of common embedding models.
     */
    public const MAX_CHARACTERS = 1800;
    public const OVERLAP_CHARACTERS = 200;

    private const BOUNDARIES = ["\n\n", '. ', '? ', '! ', "\n", ' '];

    public function __construct(
        private int $maxCharacters = self::MAX_CHARACTERS,
        private int $overlapCharacters = self::OVERLAP_CHARACTERS,
    ) {
        if ($this->maxCharacters < 100 || $this->overlapCharacters < 0 || $this->overlapCharacters >= $this->maxCharacters / 2) {
            throw new \InvalidArgumentException('Chunks need at least 100 characters and an overlap below half of them.', 1798200010);
        }
    }

    /**
     * @return list<string> empty when there is no text
     */
    public function chunk(string $title, string $content): array
    {
        $title = $this->normalize($title);
        $content = $this->normalize($content);
        if ($content === '') {
            return $title === '' ? [] : [$title];
        }

        $prefix = $title === '' ? '' : mb_substr($title, 0, intdiv($this->maxCharacters, 4)) . "\n\n";
        $budget = $this->maxCharacters - mb_strlen($prefix);

        return array_map(
            static fn (string $piece): string => $prefix . $piece,
            $this->split($content, $budget),
        );
    }

    /**
     * @return list<string>
     */
    private function split(string $content, int $budget): array
    {
        $pieces = [];
        $length = mb_strlen($content);
        $offset = 0;
        $overlap = min($this->overlapCharacters, intdiv($budget, 4));
        while ($length - $offset > $budget) {
            $candidate = mb_substr($content, $offset, $budget);
            $cut = $this->lastBoundary($candidate);
            $piece = trim(mb_substr($candidate, 0, $cut));
            if ($piece !== '') {
                $pieces[] = $piece;
            }
            $offset = $this->nextStart($content, $offset, $cut, $overlap);
        }
        $rest = trim(mb_substr($content, $offset));
        if ($rest !== '') {
            $pieces[] = $rest;
        }

        return $pieces;
    }

    /**
     * The overlap starts at a word, so no chunk begins with half of one.
     */
    private function nextStart(string $content, int $offset, int $cut, int $overlap): int
    {
        $start = $offset + max(1, $cut - $overlap);
        $space = mb_strpos($content, ' ', $start - 1);

        return $space !== false && $space + 1 < $offset + $cut ? $space + 1 : $start;
    }

    /**
     * Only the last 40 % count, so an early paragraph break does not make a tiny chunk.
     */
    private function lastBoundary(string $candidate): int
    {
        $length = mb_strlen($candidate);
        foreach (self::BOUNDARIES as $boundary) {
            $position = mb_strrpos($candidate, $boundary);
            if ($position !== false && $position >= (int)($length * 0.6)) {
                return $position + mb_strlen($boundary);
            }
        }

        return $length;
    }

    /**
     * Index content keeps the whitespace of stripped HTML, which would eat the budget.
     */
    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace(['/[ \t]+/u', '/ ?\n ?/u', '/\n{3,}/u'], [' ', "\n", "\n\n"], $text) ?? $text;

        return trim($text);
    }
}
