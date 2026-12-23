<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Application\FetchSource\Data\Read;
use App\Domain\Discovery;
use App\Domain\FeedReader;
use App\Domain\Goodreads;
use App\Domain\IncomingItems;
use App\Domain\NCore;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\Steam;
use App\Domain\Tmdb;
use App\Domain\YouTube;
use RuntimeException;

/**
 * The source read by what reads its kind: a feed by the feed reader, IMDb by `ReadImdb`,
 * MyAnimeList by `ReadMyAnimeList`, Steam by its games list, nCore by its uploads,
 * Takeouts by `ReadTakeout`, the Hungarian cinema schedule by `ReadCinemaSchedule`,
 * the owner's anime among the uploads kept by `ReadAnime`, the movies on the owner's watchlist by `ReadMovies`,
 * the chapters of the manga being read by `ReadManga`, Teletál's weekly menus by `ReadTeletal`.
 */
final readonly class ReadSource
{
    public function __construct(
        private YouTube $youtube,
        private FeedReader $feeds,
        private Goodreads $goodreads,
        private ReadImdb $imdb,
        private ReadMyAnimeList $myAnimeList,
        private Steam $steam,
        private NCore $ncore,
        private Discovery $discovery,
        private Tmdb $tmdb,
        private ReadTakeout $takeout,
        private ReadCinemaSchedule $cinema,
        private ReadAnime $anime,
        private ReadMovies $movies,
        private ReadManga $manga,
        private ReadTeletal $teletal,
    ) {
    }

    /** @throws RuntimeException a feed source without its URL: a stored source broken */
    public function __invoke(Source $source): Read
    {
        return new Read($source, match ($source->kind) {
            SourceKind::YouTube => $this->youtube->uploads($source),
            SourceKind::Feed => $this->feeds->read(
                $source->feedUrl ?? throw new RuntimeException("The feed source {$source->id} has no URL"),
                $source->itemLink,
            ),
            SourceKind::Goodreads => $this->goodreads->library($source),
            SourceKind::Imdb => ($this->imdb)($source),
            SourceKind::MyAnimeList => ($this->myAnimeList)($source),
            SourceKind::Steam => $this->steam->ownedGames(),
            SourceKind::Tmdb => $this->tmdb->refresh() ?? new IncomingItems([]),
            SourceKind::Discovery => $this->discovery->scan($source),
            SourceKind::NCore => $this->ncore->latest(),
            SourceKind::Takeout => ($this->takeout)($source),
            SourceKind::HuCinema => ($this->cinema)($source),
            SourceKind::Anime => ($this->anime)($source),
            SourceKind::Movies => ($this->movies)($source),
            SourceKind::Manga => ($this->manga)($source),
            SourceKind::Teletal => ($this->teletal)(),
        });
    }
}
