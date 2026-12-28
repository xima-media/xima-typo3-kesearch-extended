<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * One key of the files, as written there.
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

    public function error(string $message, string $field = '', bool $retryable = false): ConfigurationError
    {
        return new ConfigurationError($this->file->name, rtrim($this->section . '.' . $this->key . '.' . $field, '.'), $message, $retryable);
    }
}
