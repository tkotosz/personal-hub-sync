<?php

declare(strict_types=1);

namespace App\Application\ListWaitedMovies\Component;

use App\Application\ListWaitedMovies\Data\MoviesWaitedFor;
use App\Application\ListWaitedMovies\Data\WaitedMoviesQuery;
use App\Domain\EvenTitle;
use App\Domain\WaitedMovie;
use App\Domain\WaitedMovies;

/** The movies in the order of the titles shown. The store can be down: that throws. */
final readonly class FindWaitedMovies
{
    public function __construct(private WaitedMovies $movies)
    {
    }

    public function __invoke(WaitedMoviesQuery $query): MoviesWaitedFor
    {
        $movies = $this->movies->all();
        usort($movies, static fn (WaitedMovie $a, WaitedMovie $b): int
            => strcmp(EvenTitle::of($a->shownTitle()), EvenTitle::of($b->shownTitle())));

        return new MoviesWaitedFor($movies);
    }
}
