<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The Hungarian cinema calendar at a moment: the films kept, seen on that day in Budapest. It takes in a new edition
 * of the schedule and says what changed. A film is the same one when its title is (`ScheduledFilm::isTitledAs()`), or
 * when it has the IMDb id of a film still to open whose title is not in the edition any more: a corrected title. Two
 * films may share an IMDb id in the schedule by mistake, so the id alone does not tell them apart.
 */
final readonly class CinemaListing
{
    public const int OPENS_WITHIN_DAYS = 7;
    /** how long after its day a film is remembered: one listed again by then has moved, later it is new */
    private const int REMEMBERED_DAYS = 60;

    private DateTimeImmutable $today;

    /** @param list<CinemaFilm> $films */
    public function __construct(public array $films, private DateTimeImmutable $now)
    {
        $this->today = $now->setTimezone(new DateTimeZone('Europe/Budapest'));
    }

    /** @return list<CinemaFilm> the films listed that open this week (from Monday) or later, by day and title */
    public function calendar(): array
    {
        $monday = $this->monday();
        $films = array_values(array_filter(
            $this->films,
            static fn (CinemaFilm $film): bool => $film->listed && $film->film->day >= $monday,
        ));
        usort($films, static fn (CinemaFilm $a, CinemaFilm $b): int
            => [$a->film->day, $a->film->title(), $a->key] <=> [$b->film->day, $b->film->title(), $b->key]);

        return $films;
    }

    /** Why the edition can't be believed: it has no film to come, or less than half of those of the calendar. */
    public function refuses(CinemaEdition $edition): ?FetchProblem
    {
        $today = $this->day();
        $coming = count(array_filter(
            $edition->films,
            static fn (ScheduledFilm $film): bool => $film->day >= $today,
        ));
        $before = count(array_filter(
            $this->films,
            static fn (CinemaFilm $film): bool => $film->listed && $film->film->day >= $today,
        ));

        return $coming > 0 && $coming * 2 >= $before ? null : new FetchProblem(
            "The cinema schedule has only $coming films to come (the last one had $before)",
            'Open the latest schedule on filmforgalmazok.hu. The last good calendar stays until a whole one comes.',
        );
    }

    /**
     * The calendar as the edition has it, and what is new or moved in it. The first edition only fills the calendar.
     *
     * @return array{self, list<CinemaChange>}
     */
    public function taking(CinemaEdition $edition): array
    {
        $listed = $this->currentIn($edition);
        $before = $this->knownIn($listed);
        $today = $this->day();
        $films = [];
        $changes = [];
        foreach ($this->films as $film) {
            $films[$film->key] = $film->gone();
        }
        foreach ($listed as $row => $scheduled) {
            $known = $before[$row] ?? null;
            $key = $known->key ?? self::newKey($scheduled, $films);
            if ($key === null) {
                continue; // the same film a second time: its first day counts
            }
            $film = $known?->listedAs($scheduled) ?? new CinemaFilm($key, $scheduled);
            $films[$key] = $film;
            if ($scheduled->day < $today) {
                continue;
            }
            if ($known === null && $this->films !== []) {
                $changes[] = new CinemaChange(CinemaChangeKind::New, $film);
            } elseif ($known !== null && $known->film->day !== $scheduled->day) {
                $changes[] = new CinemaChange(CinemaChangeKind::Moved, $film, $known->film->day);
            }
        }
        $forgotten = $this->day('-' . self::REMEMBERED_DAYS . ' days');

        return [new self(array_values(array_filter(
            $films,
            static fn (CinemaFilm $film): bool => $film->film->day >= $forgotten,
        )), $this->now), $changes];
    }

    /**
     * The films that open within 7 days and were not told yet for that day, and the calendar with them told.
     *
     * @return array{self, list<CinemaChange>}
     */
    public function opening(): array
    {
        $today = $this->day();
        $until = $this->day('+' . self::OPENS_WITHIN_DAYS . ' days');
        $films = [];
        $changes = [];
        foreach ($this->films as $film) {
            $day = $film->film->day;
            if ($film->listed && $day >= $today && $day <= $until && $film->openingTold !== $day) {
                $film = $film->told();
                $changes[] = new CinemaChange(CinemaChangeKind::Opens, $film);
            }
            $films[] = $film;
        }

        return [new self($films, $this->now), $changes];
    }

    /** @return list<ScheduledFilm> the edition's films that opened before this week: the calendar takes none of them */
    public function pastIn(CinemaEdition $edition): array
    {
        $monday = $this->monday();

        return array_values(array_filter(
            $edition->films,
            static fn (ScheduledFilm $film): bool => $film->day < $monday,
        ));
    }

    /** @return list<ScheduledFilm> the edition's films of this week and later: it lists two years */
    private function currentIn(CinemaEdition $edition): array
    {
        $monday = $this->monday();

        return array_values(array_filter(
            $edition->films,
            static fn (ScheduledFilm $film): bool => $film->day >= $monday,
        ));
    }

    /**
     * Which film of the calendar each one listed is: those with the same title first, then, among the films left that
     * are still to open, the one with its IMDb id.
     *
     * @param list<ScheduledFilm> $listed
     * @return array<int, CinemaFilm> by the place in the list; a film not known is left out
     */
    private function knownIn(array $listed): array
    {
        $monday = $this->monday();
        $left = $this->films;
        $known = [];
        $same = [
            static fn (ScheduledFilm $old, ScheduledFilm $new): bool => $old->isTitledAs($new),
            static fn (ScheduledFilm $old, ScheduledFilm $new): bool
                => $new->imdbId !== null && $old->imdbId === $new->imdbId && $old->day >= $monday,
        ];
        foreach ($same as $isSame) {
            foreach ($listed as $row => $film) {
                foreach (isset($known[$row]) ? [] : $left as $place => $old) {
                    if ($isSame($old->film, $film)) {
                        $known[$row] = $old;
                        unset($left[$place]);
                        break;
                    }
                }
            }
        }

        return $known;
    }

    /**
     * @param array<string, CinemaFilm> $taken
     * @return non-empty-string|null null when the very same film has a key already
     */
    private static function newKey(ScheduledFilm $film, array $taken): ?string
    {
        $keys = $film->imdbId === null || $film->imdbId === ''
            ? [$film->name()]
            : [$film->imdbId, "{$film->imdbId} | {$film->name()}"];
        foreach ($keys as $key) {
            if (!isset($taken[$key])) {
                return $key;
            }
        }

        return null;
    }

    private function monday(): string
    {
        return $this->day('monday this week');
    }

    private function day(string $change = 'today'): string
    {
        return $this->today->modify($change)->format('Y-m-d');
    }
}
