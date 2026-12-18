<?php

declare(strict_types=1);

namespace App\Application\ListItems\Data;

use DateTimeImmutable;

/**
 * The query: a page of items, newest first (by when they were first seen), `first` of them after
 * the cursor's; only one source's when a source name is given, only those first seen at or after
 * `since` when given.
 */
final readonly class ItemsQuery
{
    /** @param int<1, 100> $first */
    public function __construct(
        public int $first,
        public ?string $after = null,
        public ?string $source = null,
        public ?DateTimeImmutable $since = null,
        public ?DateTimeImmutable $publishedSince = null,
        public ?string $channel = null,
    ) {
    }
}
