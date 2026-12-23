<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One publication of the Hungarian cinema schedule, whole: its id (another one when it was corrected), when it was
 * published, and every film in it, past ones too.
 */
final readonly class CinemaEdition
{
    /** @param list<ScheduledFilm> $films */
    public function __construct(public string $id, public DateTimeImmutable $publishedAt, public array $films)
    {
    }
}
