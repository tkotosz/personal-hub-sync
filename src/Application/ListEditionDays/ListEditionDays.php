<?php

declare(strict_types=1);

namespace App\Application\ListEditionDays;

use App\Application\ListEditionDays\Component\FindDays;
use App\Application\ListEditionDays\Data\DaysQuery;
use App\Application\ListEditionDays\Data\EditionDays;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the days that have an edition. */
final readonly class ListEditionDays
{
    /** @return Pipeline<DaysQuery, EditionDays, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DaysQuery::class, 'Edition days')->pipe(FindDays::class);
    }
}
