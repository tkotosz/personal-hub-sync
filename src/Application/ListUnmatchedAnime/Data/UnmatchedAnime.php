<?php

declare(strict_types=1);

namespace App\Application\ListUnmatchedAnime\Data;

use App\Domain\Anime;

/** The anime no upload was found for, and the names uploaded lately that belong to no anime known. */
final readonly class UnmatchedAnime
{
    /**
     * @param list<Anime> $anime by title
     * @param list<string> $names by name
     */
    public function __construct(public array $anime, public array $names)
    {
    }
}
