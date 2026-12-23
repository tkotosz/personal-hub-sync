<?php

declare(strict_types=1);

namespace App\Application\ListManga\Data;

use App\Domain\Manga;

/** The manga the owner is reading, with what was found out about each. */
final readonly class MangaBeingRead
{
    /** @param list<Manga> $manga by title */
    public function __construct(public array $manga)
    {
    }
}
