<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Quality;

/**
 * The outcome of an expectation in one language.
 *
 * @internal
 */
final readonly class ExpectationResult
{
    /**
     * @param string $site identifier, empty if the expectation belongs to no site
     * @param string $language locale like "en-US", empty if there is none
     * @param int|null $position position of the record in the results, starting at 1, null if it is not among them
     * @param string $error why the expectation could not be checked, empty if it was
     */
    public function __construct(
        public Expectation $expectation,
        public string $site,
        public string $language = '',
        public ?int $position = null,
        public string $error = '',
    ) {
    }

    public function isMet(): bool
    {
        if ($this->error !== '') {
            return false;
        }

        return $this->expectation->isAbsent
            ? $this->position === null
            : $this->position !== null && $this->position <= $this->expectation->maxPosition;
    }
}
