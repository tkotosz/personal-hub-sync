<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A film of the Hungarian cinema calendar: its key, which stays the same whatever changes about it (its IMDb id, or
 * its title and distributor), how the schedule lists it now, whether it still does, and the opening day the owner was
 * told of (null: not told yet).
 */
final readonly class CinemaFilm
{
    /** @param non-empty-string $key */
    public function __construct(
        public string $key,
        public ScheduledFilm $film,
        public bool $listed = true,
        public ?string $openingTold = null,
    ) {
    }

    public function listedAs(ScheduledFilm $film): self
    {
        return new self($this->key, $film, true, $this->openingTold);
    }

    public function gone(): self
    {
        return new self($this->key, $this->film, false, $this->openingTold);
    }

    public function told(): self
    {
        return new self($this->key, $this->film, $this->listed, $this->film->day);
    }
}
