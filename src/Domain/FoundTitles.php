<?php

declare(strict_types=1);

namespace App\Domain;

/** What is known of a movie's titles: the Hungarian one, all it is looked for by, and the year it came out. */
final readonly class FoundTitles
{
    /** @param list<MovieName> $names */
    public function __construct(public ?string $hungarianTitle, public ?int $year, public array $names)
    {
    }
}
