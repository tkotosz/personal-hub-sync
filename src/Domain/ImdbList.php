<?php

declare(strict_types=1);

namespace App\Domain;

/** What of the owner's IMDb account is exported: the ratings, or the watchlist. */
enum ImdbList: string
{
    case Ratings = 'ratings';
    case Watchlist = 'watchlist';
}
