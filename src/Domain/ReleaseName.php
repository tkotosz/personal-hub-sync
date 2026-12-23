<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A name anime are uploaded under, and which anime it is: found by its titles, chosen by the owner, or not known
 * (null). `seenAt` is its last upload.
 */
final readonly class ReleaseName
{
    public function __construct(
        public string $name,
        public ?int $animeId,
        public DateTimeImmutable $seenAt,
        public bool $chosen = false,
    ) {
    }
}
