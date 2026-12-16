<?php

declare(strict_types=1);

namespace App\Application\ShowItem;

use App\Application\Shared\ById;
use App\Application\ShowItem\Component\FindItem;
use App\Domain\Item;
use App\Domain\ItemNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: one item with all its fields. */
final readonly class ShowItem
{
    /** @return Pipeline<ById, Item, ItemNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Show item')
            ->pipe(FindItem::class);
    }
}
