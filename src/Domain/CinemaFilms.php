<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Where the films of the Hungarian cinema calendar are kept. It can be down, as a database can: that throws. */
interface CinemaFilms
{
    /**
     * Every film kept, by opening day, then key.
     *
     * @return list<CinemaFilm>
     * @throws RuntimeException the store is down
     */
    public function all(): array;

    /**
     * Keeps these films in place of all others, in the fetch's own transaction: the calendar and what is announced
     * of it change together.
     *
     * @param list<CinemaFilm> $films
     * @throws RuntimeException the store is down
     */
    public function replace(array $films): void;

    /**
     * The films that opened before the week of the last edition, which the calendar does not have, by opening day,
     * then title.
     *
     * @return list<ScheduledFilm>
     * @throws RuntimeException the store is down
     */
    public function past(): array;

    /**
     * Keeps these past films in place of all others, in the fetch's own transaction too.
     *
     * @param list<ScheduledFilm> $films
     * @throws RuntimeException the store is down
     */
    public function replacePast(array $films): void;
}
