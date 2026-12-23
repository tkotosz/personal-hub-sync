<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A trailer of a movie on YouTube. */
final readonly class Trailer
{
    /**
     * @param non-empty-string $video YouTube's id of it
     * @param DateTimeImmutable $at when it was uploaded there
     * @param bool $dub Hungarian, of a movie that is not: listed, never told
     */
    public function __construct(
        public string $video,
        public string $name,
        public string $language,
        public DateTimeImmutable $at,
        public bool $dub,
    ) {
    }

    public function url(): string
    {
        return "https://www.youtube.com/watch?v={$this->video}";
    }
}
