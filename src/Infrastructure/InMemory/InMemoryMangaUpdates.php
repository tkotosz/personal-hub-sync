<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FetchProblem;
use App\Domain\MangaRelease;
use App\Domain\MangaSeries;
use App\Domain\MangaUpdates;

/** MangaUpdates in memory, for the application tests: a search finds the series with a word of the title. */
final class InMemoryMangaUpdates implements MangaUpdates
{
    /** @var list<MangaSeries> */
    public array $series = [];

    /** @var array<int, list<MangaRelease>> by series, the latest first */
    public array $releases = [];

    /** @var list<string> the titles searched for */
    public array $searched = [];

    /** what every question gives instead of an answer */
    public ?FetchProblem $problem = null;

    public function search(string $title): array|FetchProblem
    {
        $this->searched[] = $title;
        $words = explode(' ', strtolower($title));

        return $this->problem ?? array_values(array_filter(
            $this->series,
            static fn (MangaSeries $one): bool
                => array_intersect($words, explode(' ', strtolower($one->foundAs))) !== [],
        ));
    }

    public function releases(int $seriesId): array|FetchProblem
    {
        return $this->problem ?? $this->releases[$seriesId] ?? [];
    }
}
