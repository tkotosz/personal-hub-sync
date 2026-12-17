<?php

declare(strict_types=1);

namespace App\Application\ListReleases;

use App\Domain\Calendar;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

final readonly class ListReleases
{
    /** @return Pipeline<Region, Calendar, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Region::class, 'Regional openings')->pipe(FindCalendar::class);
    }
}
