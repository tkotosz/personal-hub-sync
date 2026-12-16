<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A note: what it says, when it was written, and when the service's own event consumer
 * acknowledged its "created" event (null until then): the example's way to show an event going
 * out through the outbox and coming back in.
 */
final readonly class Note
{
    /** @param non-empty-string $id a UUIDv7, given by the store */
    public function __construct(
        public string $id,
        public NoteText $text,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $acknowledgedAt = null,
    ) {
    }
}
