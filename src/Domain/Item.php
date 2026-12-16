<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An item kept from a source: what the source gave, the hub's id for it, and when it was first seen. */
final readonly class Item
{
    /**
     * @param non-empty-string $id a UUIDv7, given by the store
     * @param non-empty-string $sourceItemId
     * @param array<string, list<string>> $fields
     */
    public function __construct(
        public string $id,
        public SourceName $source,
        public string $sourceItemId,
        public string $title,
        public ?string $url,
        public ?DateTimeImmutable $publishedAt,
        public array $fields,
        public DateTimeImmutable $firstSeenAt,
    ) {
    }
}
