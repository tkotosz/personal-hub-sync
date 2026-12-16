<?php

declare(strict_types=1);

namespace App\Application\ListSources\Data;

/** The query: a page of sources, oldest first, `first` of them after the cursor's. */
final readonly class SourcesQuery
{
    /** @param int<1, 100> $first */
    public function __construct(public int $first, public ?string $after = null)
    {
    }
}
