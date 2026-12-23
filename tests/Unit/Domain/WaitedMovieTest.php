<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\CinemaFilm;
use App\Domain\ScheduledFilm;
use App\Domain\WaitedMovie;
use PHPUnit\Framework\TestCase;

/** Unit tests of finding a movie in the cinema calendar where the calendar is not clear. */
final class WaitedMovieTest extends TestCase
{
    private const string TODAY = '2026-12-20';

    public function testOfTwoFilmsWithItsNumberTheOneWithItsTitleIsMeant(): void
    {
        $films = [
            self::film('River Song', '2026-12-24', 'tt9000001'),
            self::film('PAPER KITES', '2027-01-07', 'tt9000001'),
        ];

        self::assertSame('2027-01-07', self::movie()->inCinemas($films, [], self::TODAY)->opensOn);
        self::assertNull(self::movie()->inCinemas([$films[0], $films[0]], [], self::TODAY)->opensOn);
    }

    public function testTheFirstDayToComeCounts(): void
    {
        $films = [
            self::film('Paper Kites', '2027-02-04', 'tt9000001'),
            self::film('Paper Kites', '2026-12-17', 'tt9000001'),
            self::film('Paper Kites', '2027-01-07', 'tt9000001'),
        ];

        self::assertSame('2027-01-07', self::movie()->inCinemas($films, [], self::TODAY)->opensOn);
        self::assertSame('2027-02-04', self::movie()->inCinemas($films, [], '2027-03-01')->opensOn);
    }

    public function testAFilmWithoutANumberHasToFitTheYear(): void
    {
        self::assertSame('2027-01-07', self::movie()
            ->inCinemas([self::film('Paper Kites', '2027-01-07', null)], [], self::TODAY)->opensOn);
        self::assertNull(self::movie()
            ->inCinemas([self::film('Paper Kites', '2029-01-07', null)], [], self::TODAY)->opensOn);
        self::assertNull(self::movie()
            ->inCinemas([self::film('Paper Kites', '2027-01-07', 'tt9000009')], [], self::TODAY)->opensOn);
    }

    public function testAFilmTakenOffTheCalendarDoesNotCount(): void
    {
        $gone = self::film('Paper Kites', '2027-01-07', 'tt9000001')->gone();

        self::assertNull(self::movie()->inCinemas([$gone], [], self::TODAY)->opensOn);
    }

    public function testAPastFilmCountsOnlyWhenTheCalendarHasNone(): void
    {
        $past = [
            self::film('Paper Kites', '2025-10-02', 'tt9000001')->film,
            self::film('Paper Kites', '2026-11-26', 'tt9000001')->film,
        ];
        $coming = self::film('Paper Kites', '2027-01-07', 'tt9000001');

        self::assertSame('2026-11-26', self::movie()->inCinemas([], $past, self::TODAY)->opensOn);
        self::assertSame('2027-01-07', self::movie()->inCinemas([$coming], $past, self::TODAY)->opensOn);
        // the new showing is taken off again: what stays is the day it opened
        self::assertSame('2026-11-26', self::movie()
            ->inCinemas([$coming], $past, self::TODAY)
            ->inCinemas([$coming->gone()], $past, self::TODAY)->opensOn);
    }

    private static function movie(): WaitedMovie
    {
        return new WaitedMovie('tt9000001', 'Paper Kites', 'Paper Kites', 2026);
    }

    /** @param non-empty-string $title */
    private static function film(string $title, string $day, ?string $imdbId): CinemaFilm
    {
        return new CinemaFilm("$title $day", new ScheduledFilm($title, null, $day, [], 'Example Film', null, $imdbId));
    }
}
