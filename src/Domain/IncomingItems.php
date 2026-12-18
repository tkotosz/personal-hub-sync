<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What a fetch that worked brought: the items as the source lists them, newest first, and what
 * the source's adapter remembers for the next fetch (null: nothing to remember, as for a feed).
 */
final readonly class IncomingItems
{
    /**
     * @param list<IncomingItem> $items
     * @param array<string, string|int>|null $state
     */
    public function __construct(
        public array $items,
        public ?array $state = null,
        public ?FetchProblem $partial = null,
    ) {
    }
}
