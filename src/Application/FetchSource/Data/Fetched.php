<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Data;

use App\Domain\Item;
use App\Domain\Problem;
use App\Domain\Source;

/**
 * A fetch done: the source as it is now, the items new to it (oldest first; announced when the
 * source was announcing), and the problem when the fetch failed.
 */
final readonly class Fetched
{
    /** @param list<Item> $newItems */
    public function __construct(
        public Source $source,
        public array $newItems,
        public bool $announced,
        public ?Problem $problem = null,
    ) {
    }
}
