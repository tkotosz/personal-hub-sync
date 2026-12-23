<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A movie on the owner's IMDb watchlist: as IMDb lists it, the titles it is looked for by, when it opens in Hungary,
 * the first upload found, and its trailers. The day and the title it has in the cinema calendar are remembered, as a
 * film leaves the calendar once it has opened, and its upload comes later.
 */
final readonly class WaitedMovie
{
    /** a Hungarian title often comes later than the movie */
    private const string TITLES_LAST = '-7 days';

    /**
     * @param non-empty-string $imdbId
     * @param list<MovieName> $names
     * @param ?DateTimeImmutable $titlesAt when its titles were last looked up
     * @param ?string $opensOn the day it opens or opened in Hungary, YYYY-MM-DD
     */
    public function __construct(
        public string $imdbId,
        public string $title,
        public string $originalTitle,
        public ?int $year,
        public ?string $hungarianTitle = null,
        public array $names = [],
        public ?DateTimeImmutable $titlesAt = null,
        public ?string $opensOn = null,
        public ?string $cinemaTitle = null,
        public ?string $release = null,
        public ?string $releaseUrl = null,
        public SeenTrailers $trailers = new SeenTrailers(),
    ) {
    }

    /** The title it is known by in Hungary, as far as there is one. */
    public function shownTitle(): string
    {
        return $this->hungarianTitle ?? $this->cinemaTitle ?? $this->title;
    }

    public function url(): string
    {
        return "https://www.imdb.com/title/{$this->imdbId}/";
    }

    /** The movie as the watchlist has it now, with all that is known of it. */
    public function knownAs(self $before): self
    {
        return new self(
            $this->imdbId,
            $this->title,
            $this->originalTitle,
            $this->year ?? $before->year,
            $before->hungarianTitle,
            $before->names,
            $before->titlesAt,
            $before->opensOn,
            $before->cinemaTitle,
            $before->release,
            $before->releaseUrl,
            $before->trailers,
        );
    }

    /** @return list<string> the titles it has without looking any up */
    public function ownTitles(): array
    {
        return array_values(array_unique(array_filter(
            [$this->title, $this->originalTitle, $this->cinemaTitle ?? ''],
            static fn (string $title): bool => EvenTitle::of($title) !== '',
        )));
    }

    /** @return list<MovieName> the titles looked up, and its own; whether another movie has those is not known */
    public function lookedForAs(): array
    {
        $names = $this->names;
        foreach ($this->ownTitles() as $title) {
            if (!array_any($names, static fn (MovieName $name): bool => $name->isSameAs($title))) {
                $names[] = new MovieName($title, true);
            }
        }

        return $names;
    }

    /** Whether its titles are to be looked up: never yet, a week ago, or it has one since that was not looked up. */
    public function needsTitles(DateTimeImmutable $now): bool
    {
        return $this->titlesAt === null || $this->titlesAt <= $now->modify(self::TITLES_LAST)
            || count($this->lookedForAs()) > count($this->names);
    }

    public function titled(FoundTitles $found, DateTimeImmutable $at): self
    {
        return new self(
            $this->imdbId,
            $this->title,
            $this->originalTitle,
            $this->year ?? $found->year,
            $found->hungarianTitle,
            $found->names,
            $at,
            $this->opensOn,
            $this->cinemaTitle,
            $this->release,
            $this->releaseUrl,
            $this->trailers,
        );
    }

    /**
     * The movie as the cinema calendar has it, or, when it is not in it, as the past films have it. One that is in
     * neither keeps the day it opened; a day to come is gone: it was taken off.
     *
     * @param list<CinemaFilm> $films the calendar's
     * @param list<ScheduledFilm> $past
     */
    public function inCinemas(array $films, array $past, string $today): self
    {
        $listed = array_map(
            static fn (CinemaFilm $film): ScheduledFilm => $film->film,
            array_values(array_filter($films, static fn (CinemaFilm $film): bool => $film->listed)),
        );
        $film = $this->filmAmong($listed, $today) ?? $this->filmAmong($past, $today);

        return new self(
            $this->imdbId,
            $this->title,
            $this->originalTitle,
            $this->year,
            $this->hungarianTitle,
            $this->names,
            $this->titlesAt,
            $film === null && $this->opensOn >= $today ? null : ($film->day ?? $this->opensOn),
            $film->hungarianTitle ?? $this->cinemaTitle,
            $this->release,
            $this->releaseUrl,
            $this->trailers,
        );
    }

    public function uploaded(MovieUpload $upload): self
    {
        return new self(
            $this->imdbId,
            $this->title,
            $this->originalTitle,
            $this->year,
            $this->hungarianTitle,
            $this->names,
            $this->titlesAt,
            $this->opensOn,
            $this->cinemaTitle,
            $upload->title,
            $upload->url,
            $this->trailers,
        );
    }

    /**
     * Whether its trailers are to be looked up: once for any movie, then as long as it can't be seen, in a cinema in
     * Hungary or at home.
     */
    public function needsTrailers(DateTimeImmutable $now, string $today): bool
    {
        $isAwaited = $this->release === null && ($this->opensOn === null || $this->opensOn > $today);

        return $this->trailers->at === null || ($isAwaited && $this->trailers->areOld($now));
    }

    public function withTrailers(SeenTrailers $trailers): self
    {
        return new self(
            $this->imdbId,
            $this->title,
            $this->originalTitle,
            $this->year,
            $this->hungarianTitle,
            $this->names,
            $this->titlesAt,
            $this->opensOn,
            $this->cinemaTitle,
            $this->release,
            $this->releaseUrl,
            $trailers,
        );
    }

    /**
     * The film with its IMDb number; where two share one by mistake, the one with its title. A film without a number
     * is found by its title, when it opens around the movie's year. The first day to come counts, else the last one.
     *
     * @param list<ScheduledFilm> $films
     */
    private function filmAmong(array $films, string $today): ?ScheduledFilm
    {
        $numbered = array_filter($films, fn (ScheduledFilm $film): bool => $film->imdbId === $this->imdbId);
        $found = match (count($numbered)) {
            0 => array_filter($films, fn (ScheduledFilm $film): bool => ($film->imdbId ?? '') === ''
                && $this->isTitled($film, false)),
            1 => $numbered,
            default => array_filter($numbered, fn (ScheduledFilm $film): bool => $this->isTitled($film, true)),
        };
        usort($found, static fn (ScheduledFilm $a, ScheduledFilm $b): int => strcmp($a->day, $b->day));

        return array_find($found, static fn (ScheduledFilm $film): bool => $film->day >= $today)
            ?? ($found === [] ? null : $found[array_key_last($found)]);
    }

    private function isTitled(ScheduledFilm $film, bool $whateverTheYear): bool
    {
        $year = (int) substr($film->day, 0, 4);

        return array_any($this->lookedForAs(), fn (MovieName $name): bool
            => ($name->isSameAs($film->originalTitle) || $name->isSameAs($film->hungarianTitle ?? ''))
            && ($whateverTheYear || ($this->year === null ? !$name->shared : abs($this->year - $year) <= 1)));
    }
}
