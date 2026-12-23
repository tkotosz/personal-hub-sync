<?php

declare(strict_types=1);

namespace App\Application\ListUpcomingAnime\Data;

use App\Domain\AnimeListStatus;

/** The anime that start in these days (inclusive, YYYY-MM-DD): those in one place of the owner's list, or all. */
final readonly class UpcomingAnimeQuery
{
    public function __construct(public string $from, public string $through, public ?AnimeListStatus $list = null)
    {
    }
}
