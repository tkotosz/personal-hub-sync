<?php

declare(strict_types=1);

namespace App\Application\ListSources\ReadModel;

use App\Domain\Source;
use DateTimeImmutable;

/** A source as a list shows it: the source, how many items are kept from it, and when the newest was first seen. */
final readonly class ListedSource
{
    public function __construct(
        public Source $source,
        public int $itemCount,
        public ?DateTimeImmutable $newestItemAt,
    ) {
    }
}
