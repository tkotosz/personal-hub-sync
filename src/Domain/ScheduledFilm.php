<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A film as the distributors' schedule lists it: its title, the Hungarian one when it has one, the day it opens in
 * Hungary (YYYY-MM-DD), its genres, distributor and age rating, and its IMDb id when the schedule links it.
 */
final readonly class ScheduledFilm
{
    /**
     * @param non-empty-string $originalTitle
     * @param list<string> $genres
     */
    public function __construct(
        public string $originalTitle,
        public ?string $hungarianTitle,
        public string $day,
        public array $genres,
        public string $distributor,
        public ?string $ageRating,
        public ?string $imdbId,
    ) {
    }

    /** The title it is known by in Hungary. */
    public function title(): string
    {
        return $this->hungarianTitle ?? $this->originalTitle;
    }

    /**
     * Whether both are one film by their title: the same title, and the same IMDb id, or one of them has none yet and
     * the distributor is the same.
     */
    public function isTitledAs(self $other): bool
    {
        return self::plain($this->originalTitle) === self::plain($other->originalTitle)
            && ($this->imdbId === $other->imdbId || (($this->imdbId === null || $other->imdbId === null)
                && self::plain($this->distributor) === self::plain($other->distributor)));
    }

    /** @return non-empty-string its title and distributor: what tells it apart where the IMDb id can't */
    public function name(): string
    {
        return self::plain($this->originalTitle) . ' | ' . self::plain($this->distributor);
    }

    private static function plain(string $text): string
    {
        return mb_strtolower(trim($text));
    }
}
