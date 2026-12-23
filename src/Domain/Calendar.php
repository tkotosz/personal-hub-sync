<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final readonly class Calendar
{
    /**
     * @param list<array<string,mixed>> $films
     * @param non-empty-string $sourceId the source it comes from
     */
    public function __construct(
        public array $films,
        public ?DateTimeImmutable $refreshedAt,
        public bool $failed,
        public bool $stale,
        public string $sourceId,
    ) {
    }
}
