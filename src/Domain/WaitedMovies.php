<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * Where the movies on the owner's IMDb watchlist are kept, with what was found out about each. It can be down, as a
 * database can: that throws.
 */
interface WaitedMovies
{
    /** the source that finds them in the cinema calendar and among nCore's uploads */
    public const string SOURCE_ID = '01a28000-0000-7000-8000-00000000000c';

    /**
     * @return list<WaitedMovie> by IMDb number
     * @throws RuntimeException the store is down
     */
    public function all(): array;

    /**
     * Keeps these movies in place of all others.
     *
     * @param list<WaitedMovie> $movies
     * @throws RuntimeException the store is down
     */
    public function replace(array $movies): void;
}
