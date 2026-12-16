<?php

declare(strict_types=1);

namespace App\Application\ListItems;

use App\Application\ListItems\Component\FindItemPage;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ReadModel\ItemPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of the items kept, newest first. */
final readonly class ListItems
{
    /** @return Pipeline<ItemsQuery, ItemPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ItemsQuery::class, 'List items')
            ->pipe(FindItemPage::class);
    }
}
