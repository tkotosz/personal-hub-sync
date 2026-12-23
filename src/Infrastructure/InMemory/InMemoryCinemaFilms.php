<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CinemaFilm;
use App\Domain\CinemaFilms;

/** The films of the cinema calendar in memory, for the application tests. */
final class InMemoryCinemaFilms implements CinemaFilms
{
    /** @var list<CinemaFilm> */
    private array $films = [];

    public function all(): array
    {
        return $this->films;
    }

    public function replace(array $films): void
    {
        usort($films, static fn (CinemaFilm $a, CinemaFilm $b): int
            => [$a->film->day, $a->key] <=> [$b->film->day, $b->key]);
        $this->films = $films;
    }
}
