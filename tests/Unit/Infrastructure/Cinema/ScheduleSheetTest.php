<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Cinema;

use App\Domain\ScheduledFilm;
use App\Infrastructure\Cinema\ScheduleSheet;
use App\Tests\Support\ScheduleFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Unit tests of reading the distributors' spreadsheet: its rows, what its titles carry, and what refuses it. */
final class ScheduleSheetTest extends TestCase
{
    public function testADayHoldsForTheFilmsBelowItAndYearsAndEmptyRowsAreSkipped(): void
    {
        $films = new ScheduleSheet()->films(ScheduleFile::with([
            [null, '2026. év'],
            [null, null],
            [
                52, ScheduleFile::day('2026-12-24'), 'Moon Rider (12)', ' Holdlovas ', 'Example Film',
                'Drama, Comdey , Sci-Fi', 'https://www.imdb.com/title/tt9000001/',
            ],
            [null, null, 'Paper Boat', null, 'Sample Pictures', null, null],
            [null, null],
            [null, '2027. év'],
            [1, ScheduleFile::day('2027-01-07'), 'Snow Owl', 'Hóbagoly', 'Example Film', 'Family', null],
        ]));

        self::assertEquals([
            new ScheduledFilm(
                'Moon Rider',
                'Holdlovas',
                '2026-12-24',
                ['Drama', 'Comedy', 'Sci-Fi'],
                'Example Film',
                '12',
                'tt9000001',
            ),
            new ScheduledFilm('Paper Boat', null, '2026-12-24', [], 'Sample Pictures', null, null),
            new ScheduledFilm('Snow Owl', 'Hóbagoly', '2027-01-07', ['Family'], 'Example Film', null, null),
        ], $films);
    }

    /** @param non-empty-string $title */
    #[DataProvider('titles')]
    public function testATitleGivesItsRatingAndItsRealDay(
        string $cell,
        string $title,
        ?string $rating,
        string $day,
    ): void {
        $films = new ScheduleSheet()->films(ScheduleFile::with([
            [53, ScheduleFile::day('2026-12-31'), $cell, null, 'Example Film', null, null],
        ]));

        self::assertEquals([new ScheduledFilm($title, null, $day, [], 'Example Film', $rating, null)], $films);
    }

    /** @return iterable<string, array{string, non-empty-string, ?string, string}> */
    public static function titles(): iterable
    {
        $row = '2026-12-31';
        yield 'a rating' => ['Moon (16)', 'Moon', '16', $row];
        yield 'an expected rating' => ['Moon (16E)', 'Moon', '16', $row];
        yield 'an art film' => ['Moon (12) (ART)', 'Moon', '12', $row];
        yield 'an art film without a rating' => ['Moon (ART)', 'Moon', null, $row];
        yield 'for all' => ['Moon (KN)', 'Moon', 'KN', $row];
        yield 'adults only' => ['Moon (X – kizárólag felnőttek számára megtekinthető)', 'Moon', 'X', $row];
        yield 'brackets of the title' => ['Moon (Almost) Rising', 'Moon (Almost) Rising', null, $row];
        yield 'brackets at its end' => ['Moon (Re-Release)', 'Moon (Re-Release)', null, $row];
        yield 'an earlier start' => ['Moon (12) 12.30-tól!', 'Moon', '12', '2026-12-30'];
        yield 'a start in the next year' => ['Moon 01.02-től', 'Moon', null, '2027-01-02'];
        yield 'a start with another dot' => ['Moon (12)   12.30.-tól!', 'Moon', '12', '2026-12-30'];
        yield 'one day only' => ['Moon 01.05-én - Example Nights, csak ezen a napon', 'Moon', null, '2027-01-05'];
        yield 'from and to' => ['Moon (16) 01.04.-01.18-ig', 'Moon', '16', '2027-01-04'];
        yield 'two days' => ['Moon - 01.02.,01.06.', 'Moon', null, '2027-01-02'];
        yield 'a number of the title' => ['M00N 2.0 (16)', 'M00N 2.0', '16', $row];
        yield 'a day far away is the title\'s' => ['Moon 10.10', 'Moon 10.10', null, $row];
    }

    #[DataProvider('unexpected')]
    public function testASheetNotAsExpectedIsRefusedWhole(string $file, string $why): void
    {
        self::assertSame($why, new ScheduleSheet()->films($file));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unexpected(): iterable
    {
        $film = [52, ScheduleFile::day('2026-12-24'), 'Moon', null, 'Example Film', null, null];
        yield 'no spreadsheet' => ['<html></html>', 'it is no Excel file (.xls)'];
        yield 'another sheet' => [ScheduleFile::with([$film], 'Weeks'), 'it has no sheet Hetek'];
        yield 'another heading' => [
            ScheduleFile::with([$film], headings: ScheduleFile::headingsWith(3, 'Original')),
            'a heading is "Original" in place of "hungarian title"',
        ];
        yield 'a day that is none' => [
            ScheduleFile::with([$film, [null, 'soon', 'Paper Boat', null, null, null, null]]),
            'row 4 has no day: "soon"',
        ];
        yield 'a number that is no day' => [
            ScheduleFile::with([[null, 12, 'Paper Boat', null, null, null, null]]),
            'row 3 has no day: "12"',
        ];
        yield 'a film before any day' => [
            ScheduleFile::with([[null, null, 'Paper Boat', null, null, null, null], $film]),
            'row 3 has a film before the first day',
        ];
    }
}
