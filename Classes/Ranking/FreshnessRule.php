<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

/**
 * How fast the results of one index type lose weight, one entry of the site
 * setting: "news half-life=180 minimum=0.25 date=sortdate".
 *
 * @internal
 */
final readonly class FreshnessRule
{
    private const DEFAULTS = ['half-life' => '', 'minimum' => '0.25', 'date' => 'sortdate'];

    private function __construct(
        public string $type,
        public int $halfLifeInDays,
        public float $minimum,
        public string $dateColumn,
    ) {
    }

    /**
     * @return self|null null if the entry cannot be read
     */
    public static function fromSetting(string $entry): ?self
    {
        $parts = preg_split('/\s+/', trim($entry)) ?: [];
        $type = (string)array_shift($parts);
        $options = [];
        foreach ($parts as $part) {
            [$name, $value] = [...explode('=', $part, 2), ''];
            $options[$name] = $value;
        }
        if ($type === '' || array_diff_key($options, self::DEFAULTS) !== []) {
            return null;
        }

        ['half-life' => $halfLife, 'minimum' => $minimum, 'date' => $dateColumn] = $options + self::DEFAULTS;
        if (preg_match('/^[1-9]\d{0,4}$/D', $halfLife) !== 1
            || !is_numeric($minimum) || (float)$minimum < 0 || (float)$minimum > 1
        ) {
            return null;
        }

        return new self($type, (int)$halfLife, (float)$minimum, $dateColumn);
    }

    /**
     * Files have a subtype for their extension, like "file:pdf".
     */
    public function isForSubtype(): bool
    {
        return str_contains($this->type, ':');
    }
}
