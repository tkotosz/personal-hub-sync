<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Data;

use App\Domain\Export;
use App\Domain\Item;
use App\Domain\Problem;
use App\Domain\Source;

/**
 * A fetch done: the source as it is now, the items new to it (oldest first) or the exports it
 * made, whether they were announced (the source was announcing), and the problem when the fetch
 * failed.
 */
final readonly class Fetched
{
    /**
     * @param list<Item> $newItems
     * @param list<Export> $newExports
     */
    public function __construct(
        public Source $source,
        public array $newItems,
        public bool $announced,
        public ?Problem $problem = null,
        public array $newExports = [],
    ) {
    }
}
