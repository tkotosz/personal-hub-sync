<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\MovieUpload;
use App\Domain\MovieUploads;

/** The movie uploads among the items kept in memory, for the application tests. */
final readonly class InMemoryMovieUploads implements MovieUploads
{
    public function __construct(private InMemoryItems $items)
    {
    }

    public function kept(): array
    {
        $uploads = [];
        foreach (array_reverse($this->items->page(100, null, self::SOURCE, null)->items) as $item) {
            $uploads[] = MovieUpload::from(
                $item->title,
                $item->fields['category'][0] ?? null,
                $item->url,
                $item->publishedAt ?? $item->firstSeenAt,
            );
        }

        return array_values(array_filter($uploads));
    }
}
