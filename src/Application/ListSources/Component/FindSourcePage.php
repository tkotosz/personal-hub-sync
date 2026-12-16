<?php

declare(strict_types=1);

namespace App\Application\ListSources\Component;

use App\Application\ListSources\Data\SourcesQuery;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\ListSources\ReadModel\SourcePage;

/** The page asked for. The store can be down: that throws. */
final readonly class FindSourcePage
{
    public function __construct(private ListedSources $sources)
    {
    }

    public function __invoke(SourcesQuery $query): SourcePage
    {
        return $this->sources->page($query->first, $query->after);
    }
}
