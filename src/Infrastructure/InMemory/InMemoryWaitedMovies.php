<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\WaitedMovie;
use App\Domain\WaitedMovies;

/** The movies on the owner's watchlist in memory, for the application tests. */
final class InMemoryWaitedMovies implements WaitedMovies
{
    /** @var list<WaitedMovie> */
    private array $movies = [];

    public function all(): array
    {
        return $this->movies;
    }

    public function replace(array $movies): void
    {
        usort($movies, static fn (WaitedMovie $a, WaitedMovie $b): int => strcmp($a->imdbId, $b->imdbId));
        $this->movies = $movies;
    }
}
