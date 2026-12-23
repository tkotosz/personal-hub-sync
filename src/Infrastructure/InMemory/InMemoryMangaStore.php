<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Manga;
use App\Domain\MangaStore;

/** The manga being read in memory, for the application tests. */
final class InMemoryMangaStore implements MangaStore
{
    /** @var array<int, Manga> */
    private array $manga = [];

    public function all(): array
    {
        return array_values($this->manga);
    }

    public function follow(array $reading): void
    {
        $followed = [];
        foreach ($reading as $one) {
            $known = $this->manga[$one->id] ?? $one;
            $followed[$one->id] = new Manga(
                $one->id,
                $one->title,
                $one->englishTitle,
                $one->names,
                $one->format,
                $one->year,
                $one->chaptersRead,
                $known->series,
                $known->candidates,
                $known->searchedAt,
                $known->latest,
            );
        }
        ksort($followed);
        $this->manga = $followed;
    }

    public function keep(array $manga): void
    {
        foreach ($manga as $one) {
            if (isset($this->manga[$one->id])) {
                $this->manga[$one->id] = $one;
            }
        }
    }
}
