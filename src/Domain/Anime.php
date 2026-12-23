<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * An anime as MyAnimeList knows it: its titles, when it runs, and where it is on the owner's list. The dates are as
 * exact as MyAnimeList has them: `2027-01-08`, `2027-01`, `2027`, or null.
 */
final readonly class Anime
{
    /** a movie comes out for download long after it was in the cinemas */
    private const int MOVIE_DAYS = 730;
    private const int EARLY_DAYS = 7;
    private const int LATE_DAYS = 30;
    /** what MyAnimeList lists beside anime to watch */
    private const array CLIPS = ['music', 'cm', 'pv'];

    /** @param list<string> $names every title it goes by, the main and the English one among them */
    public function __construct(
        public int $id,
        public string $title,
        public ?string $englishTitle,
        public array $names,
        public string $format,
        public ?string $startsOn,
        public ?string $endsOn,
        public bool $finished,
        public ?AnimeListStatus $list = null,
        public int $watched = 0,
    ) {
    }

    /** The title shown: the English one where there is one. */
    public function shownTitle(): string
    {
        return $this->englishTitle ?? $this->title;
    }

    public function url(): string
    {
        return "https://myanimelist.net/anime/{$this->id}";
    }

    public function isClip(): bool
    {
        return in_array($this->format, self::CLIPS, true);
    }

    /** Whether an episode (or the movie) that comes out at that time can be of this anime. */
    public function isOutAround(DateTimeImmutable $time): bool
    {
        if ($this->startsOn === null || self::firstDay($this->startsOn) > self::day($time, self::EARLY_DAYS)) {
            return false;
        }
        if ($this->format === 'movie') {
            return self::lastDay($this->startsOn) >= self::day($time, -self::MOVIE_DAYS);
        }

        return $this->endsOn === null
            ? !$this->finished
            : self::lastDay($this->endsOn) >= self::day($time, -self::LATE_DAYS);
    }

    /** Whether it starts within these days (inclusive, YYYY-MM-DD), known at least to the month. */
    public function startsBetween(string $from, string $through): bool
    {
        return $this->startsOn !== null && strlen($this->startsOn) >= 7
            && self::firstDay($this->startsOn) <= $through && self::lastDay($this->startsOn) >= $from;
    }

    /** What it is sorted by: its first day; one known to the month only comes after that month's days. */
    public function startKey(): string
    {
        return $this->startsOn === null ? '' : self::lastDay($this->startsOn, '99');
    }

    /** Days are compared as texts, so a 31st that month does not have is no matter. */
    private static function firstDay(string $date): string
    {
        return $date . substr('0000-01-01', strlen($date));
    }

    private static function lastDay(string $date, string $day = '31'): string
    {
        return $date . substr("0000-12-$day", strlen($date));
    }

    private static function day(DateTimeImmutable $time, int $later): string
    {
        return $time->modify("$later days")->format('Y-m-d');
    }
}
