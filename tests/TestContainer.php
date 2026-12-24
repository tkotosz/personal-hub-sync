<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ListExports\ReadModel\ListedExports;
use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Domain\AnimeStore;
use App\Domain\AnimeUploads;
use App\Domain\Announcements;
use App\Domain\Calendar;
use App\Domain\CinemaFilms;
use App\Domain\CinemaSchedule;
use App\Domain\Discovery;
use App\Domain\Edition\Arrivals;
use App\Domain\Edition\Editions;
use App\Domain\Edition\Embedder;
use App\Domain\Exports;
use App\Domain\FeedReader;
use App\Domain\Files;
use App\Domain\Goodreads;
use App\Domain\Imdb;
use App\Domain\IncomingExports;
use App\Domain\IncomingItems;
use App\Domain\Items;
use App\Domain\MangaStore;
use App\Domain\MangaUpdates;
use App\Domain\MovieTitles;
use App\Domain\MovieTrailers;
use App\Domain\MovieUploads;
use App\Domain\MyAnimeList;
use App\Domain\NCore;
use App\Domain\Notices;
use App\Domain\Source;
use App\Domain\Sources;
use App\Domain\Steam;
use App\Domain\Takeouts;
use App\Domain\Tmdb;
use App\Domain\WaitedMovies;
use App\Domain\YouTube;
use App\Infrastructure\InMemory\InMemoryAnimeStore;
use App\Infrastructure\InMemory\InMemoryAnimeUploads;
use App\Infrastructure\InMemory\InMemoryAnnouncements;
use App\Infrastructure\InMemory\InMemoryArrivals;
use App\Infrastructure\InMemory\InMemoryCinemaFilms;
use App\Infrastructure\InMemory\InMemoryCinemaSchedule;
use App\Infrastructure\InMemory\InMemoryEditions;
use App\Infrastructure\InMemory\InMemoryEmbedder;
use App\Infrastructure\InMemory\InMemoryExports;
use App\Infrastructure\InMemory\InMemoryFeeds;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryImdb;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryMangaStore;
use App\Infrastructure\InMemory\InMemoryMangaUpdates;
use App\Infrastructure\InMemory\InMemoryMovieTitles;
use App\Infrastructure\InMemory\InMemoryMovieTrailers;
use App\Infrastructure\InMemory\InMemoryMovieUploads;
use App\Infrastructure\InMemory\InMemoryMyAnimeList;
use App\Infrastructure\InMemory\InMemoryNCore;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\InMemory\InMemorySteam;
use App\Infrastructure\InMemory\InMemoryTakeouts;
use App\Infrastructure\InMemory\InMemoryWaitedMovies;
use App\Tests\Support\TestClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * sources (with `imdb`, as the migration adds it), items, exports, feeds, files, IMDb and notices in
 * place of PostgreSQL and the outside, a clock the tests move, and an
 * SQLite database in memory with the service's tables for what reads the database directly
 * (health, metrics): what the application tests (Behat calls `create()` for each scenario,
 * behat.php), the port tests and the end-to-end tests run on. No broker: nothing here sends events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $items = new InMemoryItems();
        $sources = new InMemorySources($items);
        $feeds = new InMemoryFeeds();
        $clock = new TestClock();
        $sources->addCoded($clock->now()->modify('-1 day'));
        $exports = new InMemoryExports();
        $files = new InMemoryFiles();
        $imdb = new InMemoryImdb();
        $notices = new InMemoryNotices();
        $announcements = new InMemoryAnnouncements();
        $myAnimeList = new InMemoryMyAnimeList();
        $mangaUpdates = new InMemoryMangaUpdates();
        $movieTitles = new InMemoryMovieTitles();
        $movieTrailers = new InMemoryMovieTrailers();
        $steam = new InMemorySteam();
        $ncore = new InMemoryNCore();
        $takeouts = new InMemoryTakeouts($clock);
        $cinemaFilms = new InMemoryCinemaFilms();
        $cinemaSchedule = new InMemoryCinemaSchedule();

        $editions = new InMemoryEditions();
        $embedder = new InMemoryEmbedder();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryItems::class => $items,
            Items::class => $items,
            ListedItems::class => $items,
            InMemorySources::class => $sources,
            Sources::class => $sources,
            ListedSources::class => $sources,
            InMemoryFeeds::class => $feeds,
            FeedReader::class => $feeds,
            InMemoryExports::class => $exports,
            Exports::class => $exports,
            ListedExports::class => $exports,
            InMemoryFiles::class => $files,
            Files::class => $files,
            InMemoryImdb::class => $imdb,
            Imdb::class => $imdb,
            YouTube::class => new class implements YouTube {
                public function uploads(Source $source): IncomingItems
                {
                    return new IncomingItems([], []);
                }
            },
            Goodreads::class => new class implements Goodreads {
                public function library(Source $source): IncomingExports
                {
                    return new IncomingExports([], []);
                }
            },
            Arrivals::class => new InMemoryArrivals($sources, $items),
            InMemoryEditions::class => $editions,
            Editions::class => $editions,
            InMemoryEmbedder::class => $embedder,
            Embedder::class => $embedder,
            InMemoryNotices::class => $notices,
            InMemoryAnnouncements::class => $announcements,
            Announcements::class => $announcements,
            InMemoryMyAnimeList::class => $myAnimeList,
            MyAnimeList::class => $myAnimeList,
            AnimeStore::class => new InMemoryAnimeStore(),
            AnimeUploads::class => new InMemoryAnimeUploads($items),
            MangaStore::class => new InMemoryMangaStore(),
            InMemoryMangaUpdates::class => $mangaUpdates,
            MangaUpdates::class => $mangaUpdates,
            WaitedMovies::class => new InMemoryWaitedMovies(),
            MovieUploads::class => new InMemoryMovieUploads($items),
            InMemoryMovieTitles::class => $movieTitles,
            MovieTitles::class => $movieTitles,
            InMemoryMovieTrailers::class => $movieTrailers,
            MovieTrailers::class => $movieTrailers,
            InMemorySteam::class => $steam,
            Steam::class => $steam,
            InMemoryNCore::class => $ncore,
            InMemoryTakeouts::class => $takeouts,
            Takeouts::class => $takeouts,
            CinemaFilms::class => $cinemaFilms,
            InMemoryCinemaSchedule::class => $cinemaSchedule,
            CinemaSchedule::class => $cinemaSchedule,
            Tmdb::class => new class implements Tmdb {
                public function refresh(): null
                {
                    return null;
                }

                public function calendar(string $region): Calendar
                {
                    return new Calendar([], null, false, false, Tmdb::SOURCE_ID);
                }
            },
            Discovery::class => new class implements Discovery {
                public function scan(Source $source): IncomingItems
                {
                    return new IncomingItems([]);
                }
            },
            NCore::class => $ncore,
            Notices::class => $notices,
            TestClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE sources (id TEXT PRIMARY KEY, enabled BOOLEAN, failing_since TEXT)');
        $pdo->exec('CREATE TABLE items (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
