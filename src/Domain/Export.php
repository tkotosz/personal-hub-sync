<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An export kept from a source: which, the file it was written to, how many rows, and when it came. */
final readonly class Export
{
    /**
     * @param non-empty-string $id a UUIDv7, given by the store
     * @param non-empty-string $name
     */
    public function __construct(
        public string $id,
        public SourceName $source,
        public string $name,
        public SavedFile $file,
        public int $rows,
        public DateTimeImmutable $receivedAt,
    ) {
    }
}
