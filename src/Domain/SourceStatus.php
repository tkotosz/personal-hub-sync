<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * How a source's fetching goes: the last fetch, the last that worked, since when it fails (null
 * while it works), the last problem (kept after a success, so the owner can still read it), and
 * when the owner was told of the failing (once a failing streak; null while it works).
 */
final readonly class SourceStatus
{
    /** how long a source fails before the owner is told, when only time can tell (a site down) */
    public const int NOTICE_AFTER = 86400;

    public function __construct(
        public ?DateTimeImmutable $lastFetchAt = null,
        public ?DateTimeImmutable $lastSuccessAt = null,
        public ?DateTimeImmutable $failingSince = null,
        public ?Problem $lastProblem = null,
        public ?DateTimeImmutable $noticeSentAt = null,
    ) {
    }

    public function succeeded(DateTimeImmutable $at): self
    {
        return new self($at, $at, null, $this->lastProblem, null);
    }

    public function failed(Problem $problem): self
    {
        return new self(
            $problem->at,
            $this->lastSuccessAt,
            $this->failingSince ?? $problem->at,
            $problem,
            $this->noticeSentAt,
        );
    }

    /**
     * Whether the owner is to be told now: failing, not told yet in this streak, and either only
     * the owner can fix it or it has failed for a day.
     */
    public function needsNotice(): bool
    {
        if ($this->failingSince === null || $this->lastProblem === null || $this->noticeSentAt !== null) {
            return false;
        }

        return $this->lastProblem->ownerMustAct
            || $this->lastProblem->at->getTimestamp() - $this->failingSince->getTimestamp() >= self::NOTICE_AFTER;
    }

    public function noticeSent(DateTimeImmutable $at): self
    {
        return new self($this->lastFetchAt, $this->lastSuccessAt, $this->failingSince, $this->lastProblem, $at);
    }
}
