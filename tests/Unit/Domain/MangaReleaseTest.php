<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\MangaRelease;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** Unit tests of the chapter number read from what MangaUpdates calls a release. */
final class MangaReleaseTest extends TestCase
{
    /** @return iterable<string, array{string, ?int}> */
    public static function chapters(): iterable
    {
        yield 'one' => ['199', 199];
        yield 'a part' => ['53b', 53];
        yield 'parts of two' => ['52b-53a', 53];
        yield 'several' => ['107-108', 108];
        yield 'one with a decimal' => ['103.5', 103];
        yield 'the end' => ['168 + Afterword (end)', 168];
        yield 'none' => ['Afterword', null];
        yield 'nothing' => ['', null];
    }

    #[DataProvider('chapters')]
    public function testTheHighestWholeNumberCounts(string $chapter, ?int $number): void
    {
        self::assertSame($number, new MangaRelease(1, $chapter, [], new DateTimeImmutable('2026-12-20'))->number());
    }
}
