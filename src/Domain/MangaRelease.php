<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

use function Safe\preg_match_all;

/** A release on MangaUpdates: a chapter (`199`), several (`107-108`), or a part of one (`53b`), and who released it. */
final readonly class MangaRelease
{
    /**
     * @param int $id MangaUpdates' own
     * @param list<string> $groups
     * @param DateTimeImmutable $at when it was put on MangaUpdates
     */
    public function __construct(
        public int $id,
        public string $chapter,
        public array $groups,
        public DateTimeImmutable $at,
    ) {
    }

    /** The highest whole chapter number in it; null when it has none (`Afterword`). */
    public function number(): ?int
    {
        preg_match_all('/(?<![\d.])\d{1,6}/', $this->chapter, $numbers);
        $numbers = array_map(intval(...), $numbers[0]);

        return $numbers === [] ? null : max($numbers);
    }
}
