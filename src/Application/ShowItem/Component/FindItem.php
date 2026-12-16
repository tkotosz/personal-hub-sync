<?php

declare(strict_types=1);

namespace App\Application\ShowItem\Component;

use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\Shared\ById;
use App\Domain\Item;
use App\Domain\ItemNotFound;

/** The item asked for, or that there is none. The store can be down: that throws. */
final readonly class FindItem
{
    public function __construct(private ListedItems $items)
    {
    }

    public function __invoke(ById $query): Item|ItemNotFound
    {
        return $this->items->item($query->id) ?? new ItemNotFound($query->id);
    }
}
