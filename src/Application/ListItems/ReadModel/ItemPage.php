<?php

declare(strict_types=1);

namespace App\Application\ListItems\ReadModel;

use App\Domain\Item;

/** A page of items, newest first: the items, whether more follow, and how many match in all. */
final readonly class ItemPage
{
    /** @param list<Item> $items */
    public function __construct(public array $items, public bool $hasNextPage, public int $totalCount)
    {
    }
}
