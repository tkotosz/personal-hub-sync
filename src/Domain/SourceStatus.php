<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * How a source's fetching goes: the last fetch, the last that worked, since when it fails (null
 * while it works) and the last problem (kept after a success, so the owner can still read it).
 */
final readonly class SourceStatus
{
    public function __construct(
        public ?DateTimeImmutable $lastFetchAt = null,
        public ?DateTimeImmutable $lastSuccessAt = null,
        public ?DateTimeImmutable $failingSince = null,
        public ?Problem $lastProblem = null,
    ) {
    }

    public function succeeded(DateTimeImmutable $at): self
    {
        return new self($at, $at, null, $this->lastProblem);
    }

    public function failed(Problem $problem): self
    {
        return new self($problem->at, $this->lastSuccessAt, $this->failingSince ?? $problem->at, $problem);
    }
}
