<?php

declare(strict_types=1);

namespace App\Application\ListManga\Component;

use App\Application\ListManga\Data\MangaBeingRead;
use App\Application\ListManga\Data\MangaQuery;
use App\Domain\Manga;
use App\Domain\MangaStore;

/** The manga kept, by the title shown. The store can be down: that throws. */
final readonly class FindManga
{
    public function __construct(private MangaStore $store)
    {
    }

    public function __invoke(MangaQuery $query): MangaBeingRead
    {
        $manga = $this->store->all();
        usort($manga, static fn (Manga $a, Manga $b): int => strcasecmp($a->shownTitle(), $b->shownTitle()));

        return new MangaBeingRead($manga);
    }
}
