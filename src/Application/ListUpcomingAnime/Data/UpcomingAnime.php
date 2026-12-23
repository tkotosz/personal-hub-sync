<?php

declare(strict_types=1);

namespace App\Application\ListUpcomingAnime\Data;

use App\Domain\Anime;

/** The anime that start, the first ones first. */
final readonly class UpcomingAnime
{
    /** @param list<Anime> $anime */
    public function __construct(public array $anime)
    {
    }
}
