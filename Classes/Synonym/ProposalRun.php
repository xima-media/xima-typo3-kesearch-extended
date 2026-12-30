<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

/**
 * @internal
 */
final class ProposalRun
{
    private const MAX_FAILURES_IN_A_ROW = 3;

    public int $requests = 0;

    /** @var list<SynonymProposal> */
    public array $proposals = [];

    /** @var list<string> */
    public array $errors = [];

    private int $failuresInARow = 0;

    public function __construct(
        public readonly int $maxRequests,
        public readonly bool $dryRun,
    ) {
    }

    public function succeeded(): void
    {
        $this->failuresInARow = 0;
    }

    public function failed(string $error): void
    {
        $this->errors[] = $error;
        $this->failuresInARow++;
    }

    public function isAborted(): bool
    {
        return $this->failuresInARow >= self::MAX_FAILURES_IN_A_ROW;
    }

    public function isComplete(): bool
    {
        return $this->requests >= $this->maxRequests || $this->isAborted();
    }
}
