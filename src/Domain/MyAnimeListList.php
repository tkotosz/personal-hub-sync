<?php

declare(strict_types=1);

namespace App\Domain;

/** One of the owner's MyAnimeList lists: the anime list, or the manga list. */
enum MyAnimeListList: string
{
    case Anime = 'anime';
    case Manga = 'manga';
}
