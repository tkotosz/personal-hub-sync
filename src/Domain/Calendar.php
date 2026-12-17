<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final readonly class Calendar
{
    /** @param list<array<string,mixed>> $films */
    public function __construct(
        public array $films,
        public ?DateTimeImmutable $refreshedAt,
        public bool $failed,
        public bool $stale,
    ) {
    }
}
