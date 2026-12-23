<?php

declare(strict_types=1);

namespace App\Application\ListReleases;

use App\Domain\Calendar;
use App\Domain\CinemaFilm;
use App\Domain\CinemaFilms;
use App\Domain\CinemaListing;
use App\Domain\CinemaSchedule;
use App\Domain\Sources;
use App\Domain\Tmdb;
use Psr\Clock\ClockInterface;

/** A country's openings: Hungary's from its distributors' schedule, any other's from TMDB. The store can be down: that throws. */
final readonly class FindCalendar
{
    public function __construct(
        private Tmdb $tmdb,
        private CinemaFilms $films,
        private Sources $sources,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Region $region): Calendar
    {
        if ($region->country !== 'HU') {
            return $this->tmdb->calendar($region->country);
        }
        $now = $this->clock->now();
        $status = $this->sources->find(CinemaSchedule::SOURCE_ID)?->status;
        $at = $status?->lastSuccessAt;
        $failed = $status?->failingSince !== null;

        return new Calendar(
            array_map(static fn (CinemaFilm $film): array => [
                'tmdbId' => null,
                'title' => $film->film->title(),
                'originalTitle' => $film->film->originalTitle,
                'genres' => $film->film->genres,
                'imdbId' => $film->film->imdbId,
                'day' => $film->film->day,
                'limited' => false,
                'distributor' => $film->film->distributor,
            ], new CinemaListing($this->films->all(), $now)->calendar()),
            $at,
            $failed,
            $at !== null && ($failed || $at < $now->modify('-25 hours')),
            CinemaSchedule::SOURCE_ID,
        );
    }
}
