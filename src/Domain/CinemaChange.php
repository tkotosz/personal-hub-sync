<?php

declare(strict_types=1);

namespace App\Domain;

/** A change of the cinema calendar worth telling: the film as it is now, and the day it had before when it moved. */
final readonly class CinemaChange
{
    public function __construct(
        public CinemaChangeKind $kind,
        public CinemaFilm $film,
        public ?string $previousDay = null,
    ) {
    }
}
