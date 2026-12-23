<?php

declare(strict_types=1);

namespace App\Application\ListWaitedMovies;

use App\Application\ListWaitedMovies\Component\FindWaitedMovies;
use App\Application\ListWaitedMovies\Data\MoviesWaitedFor;
use App\Application\ListWaitedMovies\Data\WaitedMoviesQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the movies on the owner's watchlist, with what is known of each. */
final readonly class ListWaitedMovies
{
    /** @return Pipeline<WaitedMoviesQuery, MoviesWaitedFor, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(WaitedMoviesQuery::class, 'Waited movies')->pipe(FindWaitedMovies::class);
    }
}
