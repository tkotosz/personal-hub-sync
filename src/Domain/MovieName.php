<?php

declare(strict_types=1);

namespace App\Domain;

/** A title a movie is looked for by, and whether another movie has it too: then only an upload with the year counts. */
final readonly class MovieName
{
    public function __construct(public string $title, public bool $shared)
    {
    }

    public function isSameAs(string $title): bool
    {
        $even = EvenTitle::of($title);

        return $even !== '' && $even === EvenTitle::of($this->title);
    }
}
