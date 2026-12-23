<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FetchProblem;
use App\Domain\MovieTrailers;
use App\Domain\Trailer;

/** The movies' trailers in memory, for the application tests, which say what there is. */
final class InMemoryMovieTrailers implements MovieTrailers
{
    /** @var array<string, list<Trailer>> by IMDb number */
    public array $trailers = [];

    /** @var list<string> the movies asked for, in order */
    public array $asked = [];

    public ?FetchProblem $problem = null;

    public function of(string $imdbId): array|FetchProblem
    {
        if ($this->problem !== null) {
            return $this->problem;
        }
        $this->asked[] = $imdbId;

        return $this->trailers[$imdbId] ?? [];
    }
}
