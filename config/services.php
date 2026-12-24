<?php

declare(strict_types=1);

use App\Application\ListExports\ReadModel\ListedExports;
use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Domain\AnimeStore;
use App\Domain\AnimeUploads;
use App\Domain\Announcements;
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
use App\Domain\Items;
use App\Domain\MangaStore;
use App\Domain\MangaUpdates;
use App\Domain\MovieTitles;
use App\Domain\MovieTrailers;
use App\Domain\MovieUploads;
use App\Domain\MyAnimeList;
use App\Domain\NCore;
use App\Domain\Notices;
use App\Domain\Sources;
use App\Domain\Steam;
use App\Domain\Takeouts;
use App\Domain\Tmdb;
use App\Domain\WaitedMovies;
use App\Domain\YouTube;
use App\Infrastructure\Cinema\HttpCinemaSchedule;
use App\Infrastructure\Cinema\ScheduleSheet;
use App\Infrastructure\Embedder\HttpEmbedder;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\Feeds\FeedParser;
use App\Infrastructure\Feeds\HttpFeedReader;
use App\Infrastructure\Feeds\HttpNCore;
use App\Infrastructure\Files\HttpFiles;
use App\Infrastructure\Goodreads\HttpGoodreads;
use App\Infrastructure\Goodreads\Library;
use App\Infrastructure\Imdb\HttpImdb;
use App\Infrastructure\Imdb\TitleBasics;
use App\Infrastructure\MangaUpdates\HttpMangaUpdates;
use App\Infrastructure\MyAnimeList\HttpMyAnimeList;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresAnimeStore;
use App\Infrastructure\Postgres\PostgresAnimeUploads;
use App\Infrastructure\Postgres\PostgresAnnouncements;
use App\Infrastructure\Postgres\PostgresArrivals;
use App\Infrastructure\Postgres\PostgresCinemaFilms;
use App\Infrastructure\Postgres\PostgresDiscovery;
use App\Infrastructure\Postgres\PostgresEditions;
use App\Infrastructure\Postgres\PostgresExports;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresMangaStore;
use App\Infrastructure\Postgres\PostgresMovieUploads;
use App\Infrastructure\Postgres\PostgresNotices;
use App\Infrastructure\Postgres\PostgresSources;
use App\Infrastructure\Postgres\PostgresWaitedMovies;
use App\Infrastructure\Steam\HttpSteam;
use App\Infrastructure\Takeout\DriveTakeouts;
use App\Infrastructure\Tmdb\PostgresTmdb;
use App\Infrastructure\Tmdb\TmdbApi;
use App\Infrastructure\Tmdb\TmdbClient;
use App\Infrastructure\Tmdb\TmdbMovieTitles;
use App\Infrastructure\Tmdb\TmdbMovieTrailers;
use App\Infrastructure\YouTube\Subscriptions;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (README, "The image").

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (README, \"The image\")");

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the sources and the items brought in, kept and read in PostgreSQL
    Sources::class => PostgresSources::class,
    ListedSources::class => PostgresSources::class,
    Items::class => PostgresItems::class,
    ListedItems::class => PostgresItems::class,

    // the morning edition: made of the items, the articles compared by the platform's embedder (EMBEDDER_URL)
    Arrivals::class => PostgresArrivals::class,
    Editions::class => PostgresEditions::class,
    Embedder::class => static fn (Container $c): Embedder => new HttpEmbedder(
        HttpClient::create(),
        $c->get(Environment::class)->variable('EMBEDDER_URL'),
    ),

    // feeds read from the web (the HTTP client's own time limits are set per request)
    FeedReader::class => static fn (): FeedReader => new HttpFeedReader(HttpClient::create(), new FeedParser()),

    // exports: recorded in PostgreSQL, their files in the service's own folder of the hub's files
    // (sync/); the owner told of a failing source through the notifier (an event in the outbox)
    Exports::class => PostgresExports::class,
    ListedExports::class => PostgresExports::class,
    Notices::class => PostgresNotices::class,
    Announcements::class => PostgresAnnouncements::class,
    Files::class => static fn (Container $c): Files => new HttpFiles(
        HttpClient::create(),
        $required($c, 'SERVICE_TOKEN'),
        $c->get(Environment::class)->variable('FILES_URL') ?? 'http://files:8080',
    ),

    // the owner's IMDb account, with the cookie of the imdb connection granted to sync (personal-hub's
    // connections service): an HTTP client without a logger, as the cookie travels in its headers
    Goodreads::class => static fn (Container $c): Goodreads => new Library(
        new HttpGoodreads(
            HttpClient::create(),
            new Connections(
                HttpClient::create(),
                $required($c, 'SERVICE_TOKEN'),
                $c->get(ClockInterface::class),
                $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
            ),
            static function (int $seconds): void {
                sleep($seconds);
            },
        ),
        static fn (): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
        $c->get(ClockInterface::class),
    ),
    Imdb::class => static fn (Container $c): Imdb => new HttpImdb(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
        static function (int $seconds): void {
            sleep($seconds);
        },
    ),

    // The passkey is in the request only. No HTTP logger.
    Tmdb::class => static fn (Container $c): Tmdb => new PostgresTmdb(
        $c->get(PDO::class),
        new TmdbClient(HttpClient::create(), new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        )),
        $c->get(ClockInterface::class),
    ),
    Discovery::class => static fn (Container $c): Discovery => new PostgresDiscovery(
        $c->get(PDO::class),
        new TitleBasics(HttpClient::create()),
        500000,
    ),
    YouTube::class => static fn (Container $c): YouTube => new Subscriptions(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
        $c->get(ClockInterface::class),
    ),
    NCore::class => static fn (Container $c): NCore => new HttpNCore(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
    ),

    // the owner's Steam games, with the key and SteamID64 of the steam connection (the key in the
    // URL's query: a client without a logger)
    Steam::class => static fn (Container $c): Steam => new HttpSteam(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
    ),

    // the Google Takeouts in the owner's Google Drive, with the google-drive connection
    Takeouts::class => static fn (Container $c): Takeouts => new DriveTakeouts(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
    ),

    // the Hungarian cinema calendar, from the distributors' weekly schedule (public, no connection)
    CinemaFilms::class => PostgresCinemaFilms::class,
    CinemaSchedule::class => static fn (): CinemaSchedule => new HttpCinemaSchedule(
        HttpClient::create(),
        new ScheduleSheet(),
    ),

    // the owner's public MyAnimeList lists, with the client id of the myanimelist connection
    MyAnimeList::class => static fn (Container $c): MyAnimeList => new HttpMyAnimeList(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
    ),
    // the anime read with them, and the uploads they are looked for in: the items of the source nyaa
    AnimeStore::class => PostgresAnimeStore::class,
    AnimeUploads::class => PostgresAnimeUploads::class,
    // the manga being read, read with them, and their chapters on MangaUpdates (no account)
    MangaStore::class => PostgresMangaStore::class,
    MangaUpdates::class => static fn (): MangaUpdates => new HttpMangaUpdates(
        HttpClient::create(),
        static function (int $seconds): void {
            sleep($seconds);
        },
    ),
    // the movies on the owner's IMDb watchlist, their titles and trailers on TMDB (the token in a header:
    // a client without a logger), and the uploads they are looked for in: the items of the source ncore
    WaitedMovies::class => PostgresWaitedMovies::class,
    MovieUploads::class => PostgresMovieUploads::class,
    MovieTitles::class => TmdbMovieTitles::class,
    MovieTrailers::class => TmdbMovieTrailers::class,
    TmdbApi::class => static fn (Container $c): TmdbApi => new TmdbApi(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
    ),
    ClockInterface::class => SystemClock::class,

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id (the service consumes no events)
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'sync',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'sync',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'sync'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume where it runs). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (the OTEL_* settings): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
