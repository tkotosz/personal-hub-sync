<?php

declare(strict_types=1);

namespace App\Application\ListSources\ReadModel;

/** A page of sources, oldest first: the sources, whether more follow, and how many there are in all. */
final readonly class SourcePage
{
    /** @param list<ListedSource> $sources */
    public function __construct(public array $sources, public bool $hasNextPage, public int $totalCount)
    {
    }
}
