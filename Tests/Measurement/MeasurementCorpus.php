<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Measurement;

/**
 * Neutral records and searches for measuring the hybrid search. Each search with an
 * expected record describes it in other words, so only the semantic search can find
 * it; searches without one have no matching record at all.
 */
final class MeasurementCorpus
{
    /**
     * @return list<array{title: string, content: string}>
     */
    public static function records(): array
    {
        return array_map(
            static fn (array $row): array => ['title' => $row[0], 'content' => $row[1]],
            self::read('corpus.csv'),
        );
    }

    /**
     * @return list<array{query: string, expected: string}> expected is empty for searches without a matching record
     */
    public static function queries(): array
    {
        return array_map(
            static fn (array $row): array => ['query' => $row[0], 'expected' => $row[1]],
            self::read('queries.csv'),
        );
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private static function read(string $file): array
    {
        $handle = fopen(__DIR__ . '/' . $file, 'rb');
        if ($handle === false) {
            throw new \RuntimeException(sprintf('%s cannot be read.', $file), 1798300001);
        }

        $rows = [];
        fgetcsv($handle, escape: '');
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if (count($row) !== 2) {
                throw new \RuntimeException(sprintf('Every row of %s needs two columns.', $file), 1798300002);
            }
            $rows[] = [(string)$row[0], (string)$row[1]];
        }
        fclose($handle);

        return $rows;
    }
}
