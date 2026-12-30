<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

/**
 * Terms that find each other. In an equivalent group every term finds all
 * others, in a one-way group only the first term does.
 *
 * @internal
 */
final readonly class SynonymGroup
{
    public const MODE_EQUIVALENT = 'equivalent';
    public const MODE_ONE_WAY = 'one_way';

    /**
     * @param non-empty-list<string> $terms
     */
    private function __construct(
        public array $terms,
        public bool $isOneWay,
    ) {
    }

    /**
     * @param string $terms one term per line
     */
    public static function fromRecord(string $terms, string $mode): ?self
    {
        $uniqueTerms = self::readLines($terms);
        if (count($uniqueTerms) < 2) {
            return null;
        }

        return new self($uniqueTerms, $mode === self::MODE_ONE_WAY);
    }

    /**
     * @return list<string> the different lines regardless of case, without empty ones
     */
    public static function readLines(string $text): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string)preg_replace('/\s+/u', ' ', $line));
            if ($line !== '') {
                $lines[mb_strtolower($line)] ??= $line;
            }
        }

        return array_values($lines);
    }

    /**
     * @return non-empty-list<string> the terms whose search adds the whole group
     */
    public function getTriggerTerms(): array
    {
        return $this->isOneWay ? [$this->terms[0]] : $this->terms;
    }
}
