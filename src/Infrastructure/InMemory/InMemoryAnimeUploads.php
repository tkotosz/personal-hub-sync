<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\AnimeUpload;
use App\Domain\AnimeUploads;

/** The uploads among the items kept in memory, for the application tests. */
final readonly class InMemoryAnimeUploads implements AnimeUploads
{
    public function __construct(private InMemoryItems $items)
    {
    }

    public function kept(): array
    {
        $uploads = [];
        foreach (array_reverse($this->items->page(100, null, self::SOURCE, null)->items) as $item) {
            $upload = AnimeUpload::from($item->title, $item->url, $item->publishedAt ?? $item->firstSeenAt);
            if ($upload !== null) {
                $uploads[] = $upload;
            }
        }

        return $uploads;
    }
}
