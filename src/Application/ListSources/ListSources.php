<?php

declare(strict_types=1);

namespace App\Application\ListSources;

use App\Application\ListSources\Component\FindSourcePage;
use App\Application\ListSources\Data\SourcesQuery;
use App\Application\ListSources\ReadModel\SourcePage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of sources with their status. */
final readonly class ListSources
{
    /** @return Pipeline<SourcesQuery, SourcePage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SourcesQuery::class, 'List sources')
            ->pipe(FindSourcePage::class);
    }
}
