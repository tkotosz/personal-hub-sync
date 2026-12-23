<?php

declare(strict_types=1);

namespace App\Application\ListWaitedMovies\Data;

use App\Domain\WaitedMovie;

/** The movies on the owner's watchlist. */
final readonly class MoviesWaitedFor
{
    /** @param list<WaitedMovie> $movies by the title shown */
    public function __construct(public array $movies)
    {
    }
}
