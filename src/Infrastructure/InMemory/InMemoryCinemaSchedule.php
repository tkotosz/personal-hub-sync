<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CinemaEdition;
use App\Domain\CinemaSchedule;
use App\Domain\FetchProblem;

/** The distributors' schedule in memory, for the application tests: the edition published last, or why none comes. */
final class InMemoryCinemaSchedule implements CinemaSchedule
{
    public CinemaEdition|FetchProblem|null $published = null;

    public function latest(?string $known): CinemaEdition|FetchProblem|null
    {
        return $this->published instanceof CinemaEdition && $this->published->id === $known ? null : $this->published;
    }
}
