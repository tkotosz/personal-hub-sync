<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What reads a source: the feed adapter (any RSS or Atom feed, set up as data; its fetches give
 * items), or a coded adapter (`imdb`: its fetches give exports, files; `myanimelist` and
 * `steam`: items, one per change of a list entry or a game. nCore gives one item per movie or series upload; `takeout`:
 * exports, the Google Takeouts in the owner's Drive; `hucinema`: items, one per change of the Hungarian cinema
 * calendar; `anime`: items, the releases of the owner's anime among what `nyaa` brought in; `movies`: items, the
 * openings and the first uploads of the movies on the owner's IMDb watchlist; `teletal`: items, the weeks Teletál has
 * published a menu for; `manga`: items, the new chapters of the manga being read).
 */
enum SourceKind: string
{
    case YouTube = 'youtube';
    case Feed = 'feed';
    case Goodreads = 'goodreads';
    case Imdb = 'imdb';
    case MyAnimeList = 'myanimelist';
    case Steam = 'steam';
    case NCore = 'ncore';
    case Tmdb = 'tmdb';
    case Takeout = 'takeout';
    case HuCinema = 'hucinema';
    case Anime = 'anime';
    case Movies = 'movies';
    case Manga = 'manga';
    case Teletal = 'teletal';
    case Discovery = 'imdbdiscovery';

    /** Whether its fetches give exports (files) rather than items. */
    public function givesExports(): bool
    {
        return in_array($this, [self::Imdb, self::Goodreads, self::Takeout], true);
    }

    /** The connection a source of this kind needs (a provider of its connections.yaml), if any. */
    public function connection(): ?string
    {
        return match ($this) {
            self::YouTube => 'youtube',
            self::Feed, self::Discovery, self::HuCinema, self::Anime, self::Manga, self::Teletal => null,
            self::Goodreads => 'goodreads',
            self::Imdb => 'imdb',
            self::MyAnimeList => 'myanimelist',
            self::Tmdb, self::Movies => 'tmdb',
            self::Steam => 'steam',
            self::NCore => 'ncore',
            self::Takeout => 'google-drive',
        };
    }
}
