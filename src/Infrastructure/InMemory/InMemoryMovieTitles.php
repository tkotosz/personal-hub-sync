<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FetchProblem;
use App\Domain\FoundTitles;
use App\Domain\MovieName;
use App\Domain\MovieTitles;

/** The movies' titles in memory, for the application tests, which say what is known (`knows()`, `shared`). */
final class InMemoryMovieTitles implements MovieTitles
{
    /** @var array<string, string> the Hungarian title by IMDb number */
    public array $hungarian = [];

    /** @var list<string> the titles another movie has too */
    public array $shared = [];

    /** @var list<string> the movies asked for, in order */
    public array $asked = [];

    public ?FetchProblem $problem = null;

    public function of(string $imdbId, array $known): FoundTitles|FetchProblem
    {
        if ($this->problem !== null) {
            return $this->problem;
        }
        $this->asked[] = $imdbId;
        $hungarian = $this->hungarian[$imdbId] ?? null;
        $titles = array_values(array_unique($hungarian === null ? $known : [...$known, $hungarian]));

        return new FoundTitles($hungarian, null, array_map(
            fn (string $title): MovieName => new MovieName($title, in_array($title, $this->shared, true)),
            $titles,
        ));
    }
}
