<?php

declare(strict_types=1);

namespace App\Application\MakeEdition\Component;

use App\Application\MakeEdition\Data\DueEdition;
use App\Domain\CinemaFilm;
use App\Domain\CinemaFilms;
use App\Domain\Edition\Arrivals;
use App\Domain\Edition\Edition;
use App\Domain\Edition\Editions;
use App\Domain\Edition\Newsroom;
use App\Domain\ScheduledFilm;

/**
 * The edition made of what came in its time and kept. The owner is told that it is out, unless it is late: an edition
 * made in the afternoon is no morning news. The store can be down: that throws.
 */
final readonly class MakeAndKeep
{
    private const string LATE = '+2 hours';

    public function __construct(private Arrivals $arrivals, private CinemaFilms $films, private Editions $editions)
    {
    }

    public function __invoke(DueEdition $due): Edition
    {
        $day = $due->day;
        $opening = array_filter(
            $this->films->all(),
            static fn (CinemaFilm $film): bool => $film->listed && $film->film->day === $day->asString(),
        );
        $edition = Newsroom::edition(
            $day,
            $due->now,
            $this->arrivals->articles($day->from(), $day->until()),
            $this->arrivals->videos($day->from(), $day->until()),
            array_values(array_map(static fn (CinemaFilm $film): ScheduledFilm => $film->film, $opening)),
        );
        $this->editions->keep(
            $edition,
            $edition->headlines !== [] && $due->now < $day->until()->modify(self::LATE),
        );

        return $edition;
    }
}
