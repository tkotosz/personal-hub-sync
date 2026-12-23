<?php

declare(strict_types=1);

namespace App\Domain;

/** Where a movie's Hungarian and other titles are looked up, by its IMDb number. */
interface MovieTitles
{
    /**
     * The movie's titles, the ones given among them, each with whether another movie that is out has it too. A movie
     * that is not known there has only the ones given. Whatever goes wrong is a problem returned, not thrown.
     *
     * @param list<string> $known
     */
    public function of(string $imdbId, array $known): FoundTitles|FetchProblem;
}
