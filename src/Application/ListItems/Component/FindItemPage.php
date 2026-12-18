<?php

declare(strict_types=1);

namespace App\Application\ListItems\Component;

use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ReadModel\ItemPage;
use App\Application\ListItems\ReadModel\ListedItems;

/** The page asked for. The store can be down: that throws. */
final readonly class FindItemPage
{
    public function __construct(private ListedItems $items)
    {
    }

    public function __invoke(ItemsQuery $query): ItemPage
    {
        return $this->items->page(
            $query->first,
            $query->after,
            $query->source,
            $query->since,
            $query->publishedSince,
            $query->channel,
        );
    }
}
