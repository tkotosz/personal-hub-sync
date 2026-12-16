<?php

declare(strict_types=1);

namespace App\Application\FindDueSources;

use App\Application\FindDueSources\Component\FindDue;
use App\Application\FindDueSources\Data\DueQuery;
use App\Application\FindDueSources\Data\DueSources;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the sources due for a fetch now (the worker fetches each in a run of its own). */
final readonly class FindDueSources
{
    /** @return Pipeline<DueQuery, DueSources, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DueQuery::class, 'Find due sources')
            ->pipe(FindDue::class);
    }
}
