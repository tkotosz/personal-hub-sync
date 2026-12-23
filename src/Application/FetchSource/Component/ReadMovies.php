<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\BudapestTime;
use App\Domain\CinemaFilms;
use App\Domain\CinemaListing;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\MovieTitles;
use App\Domain\MovieUploads;
use App\Domain\Source;
use App\Domain\WaitedMovie;
use App\Domain\WaitedMovies;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The movies on the owner's watchlist found in what other sources brought in: each one that opens in Hungary within 7
 * days, each that opens today (both from 8:00 on), and the first upload of each to nCore. Only their titles are asked
 * for outside, for a few movies a fetch. When that fails, the rest is found all the same. An opening is one item for
 * each day it is set to, so one that moves is told again.
 */
final readonly class ReadMovies
{
    private const int TITLES_A_FETCH = 20;

    public function __construct(
        private WaitedMovies $movies,
        private MovieTitles $titles,
        private CinemaFilms $films,
        private MovieUploads $uploads,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Source $source): IncomingItems
    {
        $now = $this->clock->now();
        $time = new BudapestTime($now);
        $films = $this->films->all();
        $past = $this->films->past();
        $uploads = $this->uploads->kept();
        $problem = null;
        $asked = 0;
        $movies = [];
        $items = [];
        foreach ($this->movies->all() as $movie) {
            $movie = $movie->inCinemas($films, $past, $time->today());
            if ($problem === null && $asked < self::TITLES_A_FETCH && $movie->needsTitles($now)) {
                $asked++;
                $found = $this->titles->of($movie->imdbId, $movie->ownTitles());
                if ($found instanceof FetchProblem) {
                    $problem = $found;
                } else {
                    $movie = $movie->titled($found, $now);
                }
            }
            $opening = $time->isDaytime() ? self::opening($movie, $time) : null;
            if ($opening !== null) {
                $items[] = $opening;
            }
            $upload = $movie->release !== null ? null
                : array_find($uploads, static fn ($upload): bool => $upload->isOf($movie));
            if ($upload !== null) {
                $movie = $movie->uploaded($upload);
                $items[] = self::item($movie, 'download', 'on nCore', $upload->url, $upload->at, [
                    'release' => [$upload->title],
                ]);
            }
            $movies[] = $movie;
        }
        $this->movies->replace($movies);

        return new IncomingItems(array_reverse($items), $source->state, $problem);
    }

    private static function opening(WaitedMovie $movie, BudapestTime $time): ?IncomingItem
    {
        $day = $movie->opensOn;
        if ($day === $time->today()) {
            return self::item($movie, 'cinema', 'in cinemas', $movie->url(), null, ['day' => [$day]]);
        }
        $days = array_find(
            range(1, CinemaListing::OPENS_WITHIN_DAYS),
            static fn (int $days): bool => $time->in($days) === $day,
        );

        return $day === null || $days === null ? null : self::item($movie, 'opens', "opens $day", $movie->url(), null, [
            'day' => [$day],
            'days' => [(string) $days],
        ]);
    }

    /**
     * @param 'opens'|'cinema'|'download' $change
     * @param array<string, list<string>> $fields
     */
    private static function item(
        WaitedMovie $movie,
        string $change,
        string $what,
        ?string $url,
        ?DateTimeImmutable $at,
        array $fields,
    ): IncomingItem {
        return new IncomingItem(
            implode(':', [$movie->imdbId, $change, ...($fields['day'] ?? [])]),
            "{$movie->shownTitle()}: $what",
            $url,
            $at,
            [
                'change' => [$change],
                'imdbId' => [$movie->imdbId],
                'movie' => [$movie->shownTitle()],
                'originalTitle' => [$movie->originalTitle],
                ...($movie->year === null ? [] : ['year' => [(string) $movie->year]]),
                ...$fields,
            ],
        );
    }
}
