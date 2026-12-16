<?php

declare(strict_types=1);

namespace App\Domain;

/** What a fetch that worked brought: the items as the source lists them, newest first. */
final readonly class IncomingItems
{
    /** @param list<IncomingItem> $items */
    public function __construct(public array $items)
    {
    }
}
