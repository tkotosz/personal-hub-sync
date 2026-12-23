<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Imdb;

use App\Domain\WaitedMovie;
use App\Infrastructure\Imdb\WatchlistCsv;
use PHPUnit\Framework\TestCase;

/** Unit tests of reading IMDb's watchlist export (made-up titles under its real columns). */
final class WatchlistCsvTest extends TestCase
{
    private const string HEADER = 'Position,Const,Created,Modified,Description,Title,Original Title,URL,Title Type,'
        . "IMDb Rating,Runtime (mins),Year,Genres,Num Votes,Release Date,Directors,Your Rating,Date Rated\n";

    public function testTheMoviesAreReadNoSeries(): void
    {
        $csv = "\xEF\xBB\xBF" . self::HEADER
            . "1,tt9000001,2026-11-02,2026-11-02,\"Saw the trailer,\nlooks good\",Papírsárkányok,Paper Kites,"
            . "https://www.imdb.com/title/tt9000001/,Movie,7.4,118,2026,Drama,2345,2026-09-12,Mira Holt,,\n"
            . "2,tt9000002,2026-11-05,2026-11-06,,Harbor Lights,Harbor Lights,,TV Series,8.1,50,2023,Crime,6789,,,,\n"
            . "3,not-an-id,2026-11-07,2026-11-07,,Broken Row,Broken Row,,Movie,,,,,,,,,\n"
            . "\n"
            . "4,tt9000004,2026-11-08,2026-11-08,,River Song,,,TV Movie,,,,,,,,,\n";

        self::assertEquals([
            new WaitedMovie('tt9000001', 'Papírsárkányok', 'Paper Kites', 2026),
            new WaitedMovie('tt9000004', 'River Song', 'River Song', null),
        ], WatchlistCsv::movies($csv));
    }

    public function testAnEmptyWatchlistHasNoMovieAndAnotherFileIsNone(): void
    {
        self::assertSame([], WatchlistCsv::movies(self::HEADER));
        self::assertNull(WatchlistCsv::movies("Const,Your Rating\ntt9000001,8\n"));
        self::assertNull(WatchlistCsv::movies(''));
    }
}
