<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The Hungarian cinema schedule as the film distributors' association publishes it, every Thursday. Whatever goes
 * wrong is a problem returned, not thrown; a sheet that is not as expected is one too, never half an edition.
 */
interface CinemaSchedule
{
    public const string SOURCE_ID = '01a28000-0000-7000-8000-00000000000a';

    /** The latest edition; null when it is the known one (by its id), which is then not downloaded again. */
    public function latest(?string $known): CinemaEdition|FetchProblem|null;
}
