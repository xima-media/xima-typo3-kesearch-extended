<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * One key of the files, as written there.
 *
 * @internal
 */
final readonly class Definition
{
    public function __construct(
        public string $section,
        public string $key,
        public mixed $values,
        public ConfigurationFile $file,
    ) {
    }

    public function isDisabled(): bool
    {
        return is_array($this->values) && ($this->values['disabled'] ?? false) === true;
    }

    /**
     * @return list<string>|null null unless the field is a list of single-line texts
     */
    public function lines(string $field): ?array
    {
        $lines = is_array($this->values) ? $this->values[$field] ?? null : null;
        if (!is_array($lines) || !array_is_list($lines)) {
            return null;
        }
        $texts = array_filter($lines, static fn (mixed $line): bool => is_string($line) && preg_match('/\R/u', $line) === 0);

        return count($texts) === count($lines) ? array_values($texts) : null;
    }

    public function error(string $message, string $field = '', bool $retryable = false): ConfigurationError
    {
        return new ConfigurationError($this->file->name, rtrim($this->section . '.' . $this->key . '.' . $field, '.'), $message, $retryable);
    }
}
