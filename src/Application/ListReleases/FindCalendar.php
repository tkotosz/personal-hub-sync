<?php

declare(strict_types=1);

namespace App\Application\ListReleases;

use App\Domain\Calendar;
use App\Domain\Tmdb;

final readonly class FindCalendar
{
    public function __construct(private Tmdb $tmdb)
    {
    }

    public function __invoke(Region $region): Calendar
    {
        return $this->tmdb->calendar($region->country);
    }
}
