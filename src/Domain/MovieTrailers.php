<?php

declare(strict_types=1);

namespace App\Domain;

/** Where a movie's trailers are looked up, by its IMDb number. */
interface MovieTrailers
{
    /**
     * Its official trailers in English and in its own language, and the Hungarian ones, official or not. A movie that
     * is not known there has none. Whatever goes wrong is a problem returned, not thrown.
     *
     * @return list<Trailer>|FetchProblem
     */
    public function of(string $imdbId): array|FetchProblem;
}
