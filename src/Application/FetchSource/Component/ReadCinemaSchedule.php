<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\CinemaChange;
use App\Domain\CinemaChangeKind;
use App\Domain\CinemaEdition;
use App\Domain\CinemaFilms;
use App\Domain\CinemaListing;
use App\Domain\CinemaSchedule;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Source;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The Hungarian cinema schedule read: a new edition replaces the calendar, and its new and moved films are items; so
 * are the films about to open, looked at in every fetch, also when no edition came or it was refused. What is
 * remembered: the edition taken in, and when it was published. No new one for 21 days is a problem: the association
 * publishes every week. The films an edition lists that opened before this week are kept beside the calendar, for the
 * movies the owner waits for; nothing is told of them.
 */
final readonly class ReadCinemaSchedule
{
    private const int LATE_AFTER_DAYS = 21;

    public function __construct(
        private CinemaSchedule $schedule,
        private CinemaFilms $films,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Source $source): IncomingItems
    {
        $now = $this->clock->now();
        $state = $source->state;
        $listing = new CinemaListing($this->films->all(), $now);
        $known = $state['edition'] ?? null;
        $latest = $this->schedule->latest(is_string($known) ? $known : null);
        $problem = $latest instanceof CinemaEdition ? $listing->refuses($latest) : null;
        $changes = [];
        if ($latest instanceof FetchProblem) {
            $problem = $latest;
        } elseif ($latest !== null && $problem === null) {
            $this->films->replacePast($listing->pastIn($latest));
            [$listing, $changes] = $listing->taking($latest);
            $state = ['edition' => $latest->id, 'publishedAt' => $latest->publishedAt->getTimestamp()];
        }
        [$listing, $openings] = $listing->opening();
        $this->films->replace($listing->films);
        $edition = is_string($state['edition'] ?? null) ? $state['edition'] : '';

        return new IncomingItems(
            // newest first, as every source lists its items: the last one is announced first
            array_reverse(array_map(
                static fn (CinemaChange $change): IncomingItem => self::item($change, $edition),
                [...$changes, ...$openings],
            )),
            $state,
            $problem ?? self::late($state['publishedAt'] ?? null, $now),
        );
    }

    /** A film that moves back and forth has another item each time: the edition is in a move's id. */
    private static function item(CinemaChange $change, string $edition): IncomingItem
    {
        $film = $change->film->film;
        $id = "{$change->kind->value} {$change->film->key}@{$film->day}";
        $fields = [
            'change' => [$change->kind->value],
            'key' => [$change->film->key],
            'day' => [$film->day],
            'originalTitle' => [$film->originalTitle],
            'genres' => $film->genres,
            'genreText' => [implode(', ', $film->genres)],
            'distributor' => [$film->distributor],
        ];
        $optional = [
            'previousDay' => $change->previousDay,
            'hungarianTitle' => $film->hungarianTitle,
            'imdbId' => $film->imdbId,
            'ageRating' => $film->ageRating,
        ];
        foreach ($optional as $name => $value) {
            if ($value !== null) {
                $fields[$name] = [$value];
            }
        }

        return new IncomingItem(
            $change->kind === CinemaChangeKind::Moved ? "$id/$edition" : $id,
            $film->title(),
            $film->imdbId === null ? null : "https://www.imdb.com/title/{$film->imdbId}/",
            null,
            $fields,
        );
    }

    private static function late(string|int|null $publishedAt, DateTimeImmutable $now): ?FetchProblem
    {
        $days = is_int($publishedAt) ? intdiv($now->getTimestamp() - $publishedAt, 86400) : 0;

        return $days < self::LATE_AFTER_DAYS ? null : new FetchProblem(
            "No new cinema schedule came for $days days",
            'Look at filmforgalmazok.hu whether the association still publishes it, and where.',
        );
    }
}
