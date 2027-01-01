<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Anime;
use App\Domain\AnimeSeason;
use App\Domain\AnimeUpload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of the anime's dates, of the seasons, and of what an upload's title says. */
final class AnimeTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, ?string, bool, bool}> */
    public static function runs(): iterable
    {
        yield 'running, no end known' => ['tv', '2026-10-04', null, false, true];
        yield 'over, but no end known' => ['tv', '2026-10-04', null, true, false];
        yield 'starts in 7 days' => ['tv', '2026-12-27', null, false, true];
        yield 'starts in 8 days' => ['tv', '2026-12-28', null, false, false];
        yield 'starts this month' => ['tv', '2026-12', null, false, true];
        yield 'ended 30 days ago' => ['tv', '2026-10-04', '2026-11-20', true, true];
        yield 'ended 31 days ago' => ['tv', '2026-10-04', '2026-11-19', true, false];
        yield 'ended last month' => ['tv', '2026-10-04', '2026-11', true, true];
        yield 'a movie of last year' => ['movie', '2025-07-01', '2025-07-01', true, true];
        yield 'a movie of long ago' => ['movie', '2024-12-19', '2024-12-19', true, false];
    }

    #[DataProvider('runs')]
    public function testItIsOutAroundItsRun(
        string $format,
        ?string $starts,
        ?string $ends,
        bool $finished,
        bool $out,
    ): void {
        $anime = new Anime(1, 'Hoshi no Minato', null, [], $format, $starts, $ends, $finished);

        self::assertSame($out, $anime->isOutAround(new DateTimeImmutable('2026-12-20T12:00:00Z')));
    }

    public function testTheSeasonsFollowEachOther(): void
    {
        $names = [];
        foreach (['2026-12-31', '2027-01-01', '2027-03-31', '2027-04-01', '2027-07-01'] as $day) {
            $season = AnimeSeason::at(new DateTimeImmutable($day));
            $names[] = implode(' < ', array_map(
                static fn (AnimeSeason $one): string => "{$one->name()} {$one->year}",
                [$season->previous(), $season, $season->next()],
            ));
        }

        self::assertSame([
            'summer 2026 < fall 2026 < winter 2027',
            'fall 2026 < winter 2027 < spring 2027',
            'fall 2026 < winter 2027 < spring 2027',
            'winter 2027 < spring 2027 < summer 2027',
            'spring 2027 < summer 2027 < fall 2027',
        ], $names);
    }

    /** @return iterable<string, array{string, ?string, ?string}> */
    public static function uploads(): iterable
    {
        yield 'an episode' => ['[SubsPlease] Hoshi no Minato - 07 (1080p) [A1B2C3D4].mkv', 'Hoshi no Minato', '7'];
        yield 'episode 0' => ['[SubsPlease] Hoshi no Minato - 00 (1080p) [A1B2C3D4].mkv', 'Hoshi no Minato', '0'];
        yield 'between two' => ['[SubsPlease] Hoshi no Minato - 12.5 (1080p) [A1].mkv', 'Hoshi no Minato', '12.5'];
        yield 'corrected' => ['[SubsPlease] Hoshi no Minato - 1123v2 (1080p) [A1].mkv', 'Hoshi no Minato', '1123'];
        yield 'a dash in the name' => ['[SubsPlease] Hoshi - Minato - 07 (1080p) [A1].mkv', 'Hoshi - Minato', '7'];
        yield 'a movie' => ['[SubsPlease] Hoshi Movie 2 - Minato (1080p) [A1].mkv', 'Hoshi Movie 2 - Minato', null];
        yield 'a batch' => ['[SubsPlease] Hoshi no Minato (01-12) (1080p) [Batch]', null, null];
        yield 'smaller' => ['[SubsPlease] Hoshi no Minato - 07 (720p) [A1B2C3D4].mkv', null, null];
        $erai = '[Erai-raws] Hoshi no Minato';
        $web = '[1080p CR WEB-DL AVC AAC][MultiSub][A1B2C3D4]';
        yield 'of Erai-raws' => ["$erai - 07 $web", 'Hoshi no Minato', '7'];
        yield 'of Erai-raws, corrected' => ["$erai - 07v2 (CA) $web", 'Hoshi no Minato', '7'];
        yield 'of Erai-raws, in a language' => ["$erai - 07 (JA) $web", 'Hoshi no Minato', '7'];
        yield 'of Erai-raws, the last' => ["$erai - 12 END $web", 'Hoshi no Minato', '12'];
        yield 'of Erai-raws, a movie' => ["$erai $web", 'Hoshi no Minato', null];
        yield 'of Erai-raws, a batch' => ["$erai - 01 ~ 12 $web", null, null];
        yield 'of Erai-raws, smaller' => ["$erai - 07 [720p CR WEB-DL AVC AAC][MultiSub][A1B2C3D4]", null, null];
        yield 'of others' => ['[Others] Hoshi no Minato - 07 (1080p) [A1B2C3D4].mkv', null, null];
    }

    #[DataProvider('uploads')]
    public function testAnUploadsTitleIsRead(string $title, ?string $name, ?string $episode): void
    {
        $upload = AnimeUpload::from($title, null, new DateTimeImmutable('2026-12-20T12:00:00Z'));

        self::assertSame($name, $upload?->name);
        self::assertSame($episode, $upload?->episode);
    }
}
