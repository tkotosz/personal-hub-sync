<?php

declare(strict_types=1);

namespace App\Domain;

/** Where an anime is on the owner's MyAnimeList, as far as releases matter: being watched, or planned. */
enum AnimeListStatus: string
{
    case Watching = 'watching';
    case Planned = 'plan_to_watch';
}
