<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\MovieName;
use App\Domain\MovieUpload;
use App\Domain\WaitedMovie;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** Unit tests of reading nCore's upload titles: where the movie's title ends, and which year is meant. */
final class MovieUploadTest extends TestCase
{
    /** @return iterable<string, array{string, string, ?int, bool}> the upload, the movie's title and year, found or not */
    public static function uploads(): iterable
    {
        yield 'dots, year and tags' => ['Paper.Kites.2026.1080p.WEB-DL.H.264.HuN-GROUP', 'Paper Kites', 2026, true];
        yield 'a language before the picture' => ['Paper.Kites.2026.HUN.1080p.WEB-DL-GROUP', 'Paper Kites', 2026, true];
        yield 'no year, a language' => ['Paper.Kites.HUN.1080p.WEB-DL-GROUP', 'Paper Kites', 2026, true];
        yield 'one year off' => ['Paper.Kites.2025.1080p.HuN-GROUP', 'Paper Kites', 2026, true];
        yield 'two years off' => ['Paper.Kites.2024.1080p.HuN-GROUP', 'Paper Kites', 2026, false];
        yield 'a year in the title' => ['Harbor.2000-ben.1976.1080p.HuN-GROUP', 'Harbor 2000-ben', 1976, true];
        yield 'a title that ends in a year' => ['Night Harbor 2049 1080p', 'Night Harbor 2049', 2017, true];
        yield 'both' => ['Night.Harbor.2049.2017.1080p.HuN-GROUP', 'Night Harbor 2049', 2017, true];
        yield 'a title that is a year' => ['1984.2026.1080p.HuN-GROUP', '1984', 2026, true];
        yield 'a tag in the title' => ["Harbor's Web 1080p", "Harbor's Web", 2026, true];
        yield 'an ampersand' => ['Kites &amp Co 1080p', 'Kites and amp Co', 2026, true];
        yield 'a part of the title' => ['Paper.Kites.Return.2026.1080p.HuN-GROUP', 'Paper Kites', 2026, false];
        yield 'a year not known, the title its own' => ['Paper.Kites.2024.1080p.HuN-GROUP', 'Paper Kites', null, true];
        yield 'no title' => ['1080p', 'Paper Kites', 2026, false];
        yield 'a title in no Latin letters' => ['紙の凧 1080p', '星の港', 2026, false];
    }

    #[DataProvider('uploads')]
    public function testAnUploadIsOfTheMovieWithItsTitleAndYear(
        string $upload,
        string $title,
        ?int $year,
        bool $found,
    ): void {
        $movie = new WaitedMovie('tt9000001', $title, $title, $year, null, [new MovieName($title, false)]);

        self::assertSame($found, self::upload($upload)->isOf($movie));
    }

    public function testATitleOfTwoMoviesNeedsTheYear(): void
    {
        $title = 'Paper Kites';
        $movie = new WaitedMovie('tt9000001', $title, $title, 2026, null, [new MovieName($title, true)]);
        $noYear = new WaitedMovie('tt9000001', $title, $title, null, null, [new MovieName($title, true)]);

        self::assertTrue(self::upload('Paper Kites (2026) 1080p')->isOf($movie));
        self::assertFalse(self::upload('Paper Kites 1080p')->isOf($movie));
        self::assertFalse(self::upload('Paper Kites (2026) 1080p')->isOf($noYear));
    }

    public function testOnlyMoviesInHungarianHdCount(): void
    {
        $at = new DateTimeImmutable('2026-12-20T10:00:00Z');

        self::assertNull(MovieUpload::from('Paper Kites 1080p', 'Sorozat (HUN HD)', null, $at));
        self::assertNull(MovieUpload::from('Paper Kites', 'Film (HUN SD)', null, $at));
        self::assertNull(MovieUpload::from('Paper Kites 1080p', null, null, $at));
        self::assertSame('Paper Kites 1080p', self::upload('Paper Kites 1080p [Film (HUN HD)]')->title);
    }

    private static function upload(string $title): MovieUpload
    {
        $upload = MovieUpload::from($title, 'Film (HUN HD)', null, new DateTimeImmutable('2026-12-20T10:00:00Z'));
        self::assertNotNull($upload);

        return $upload;
    }
}
