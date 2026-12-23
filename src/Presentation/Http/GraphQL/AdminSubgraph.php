<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddFeed\AddFeed;
use App\Application\AddFeed\Data\NewFeed;
use App\Application\AskFetch\AskFetch;
use App\Application\ChangeSource\ChangeSource;
use App\Application\ChangeSource\Data\SourceChanges;
use App\Application\ChooseMangaSeries\ChooseMangaSeries;
use App\Application\ChooseMangaSeries\Data\MangaSeriesChoice;
use App\Application\ChooseMangaSeries\Error\MangaNotFound;
use App\Application\ChooseMangaSeries\Error\SeriesNotOffered;
use App\Application\ChooseReleaseName\ChooseReleaseName;
use App\Application\ChooseReleaseName\Data\ReleaseNameChoice;
use App\Application\ChooseReleaseName\Error\AnimeNotFound;
use App\Application\ChooseReleaseName\Error\ReleaseNameNotSeen;
use App\Application\DeleteFeed\DeleteFeed;
use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\ListExports\Data\ExportsQuery;
use App\Application\ListExports\ListExports;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\ListManga\Data\MangaQuery;
use App\Application\ListManga\ListManga;
use App\Application\ListReleases\ListReleases;
use App\Application\ListReleases\Region;
use App\Application\ListSources\Data\SourcesQuery;
use App\Application\ListSources\ListSources;
use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\ListTeletalMenus\Data\TeletalMenusQuery;
use App\Application\ListTeletalMenus\ListTeletalMenus;
use App\Application\ListUnmatchedAnime\Data\UnmatchedAnimeQuery;
use App\Application\ListUnmatchedAnime\ListUnmatchedAnime;
use App\Application\ListUpcomingAnime\Data\UpcomingAnimeQuery;
use App\Application\ListUpcomingAnime\ListUpcomingAnime;
use App\Application\ListWaitedMovies\Data\WaitedMoviesQuery;
use App\Application\ListWaitedMovies\ListWaitedMovies;
use App\Application\Shared\ById;
use App\Application\ShowItem\ShowItem;
use App\Application\ShowSource\ShowSource;
use App\Application\ShowTeletalDish\Data\DishQuery;
use App\Application\ShowTeletalDish\ShowTeletalDish;
use App\Domain\Allergen;
use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\Export;
use App\Domain\FetchProblem;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\InvalidSourceName;
use App\Domain\Item;
use App\Domain\ItemLink;
use App\Domain\ItemNotFound;
use App\Domain\Manga;
use App\Domain\MangaSeries;
use App\Domain\MovieName;
use App\Domain\MyAnimeList;
use App\Domain\NotAFeed;
use App\Domain\Problem;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceNameTaken;
use App\Domain\SourceNotFound;
use App\Domain\Teletal;
use App\Domain\TeletalCourse;
use App\Domain\TeletalDetails;
use App\Domain\TeletalDish;
use App\Domain\TeletalDishNotFound;
use App\Domain\TeletalMenu;
use App\Domain\Trailer;
use App\Domain\WaitedMovie;
use App\Domain\YouTube;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use GraphQL\Error\UserError;
use PersonalHub\Sdk\GraphQL\Connection;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\base64_decode;
use function Safe\file_get_contents;
use function Safe\preg_match;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by running a use case. Expected problems come back as `userErrors`; a store
 * that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly ClockInterface $clock)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.syncReleases' => fn (mixed $root, array $args): array => $this->releases($args),
                'Query.syncUpcomingAnime' => fn (mixed $root, array $args): array => $this->upcomingAnime($args),
                'Query.syncUnmatchedAnime' => fn (): array => $this->unmatchedAnime(),
                'Query.syncWaitedMovies' => fn (): array => $this->waitedMovies(),
                'Query.syncManga' => fn (): array => $this->manga(),
                'Query.syncTeletalWeeks' => fn (): array => $this->teletalWeeks(),
                'Query.syncTeletalMenu' => fn (mixed $root, array $args): ?array => $this->teletalMenu(
                    self::string($args, 'week'),
                ),
                'Query.syncTeletalDetails' => fn (mixed $root, array $args): ?array => $this->teletalDetails($args),
                'Query.syncSources' => fn (mixed $root, array $args): array => $this->sources($args),
                'Query.syncSource' => fn (mixed $root, array $args): ?array => $this->source(self::id($args)),
                'Query.syncYouTubeUploads' => fn (mixed $root, array $args): array => $this->items($args, true),
                'Query.syncItems' => fn (mixed $root, array $args): array => $this->items($args),
                'Query.syncItem' => fn (mixed $root, array $args): ?array => $this->item(self::id($args)),
                'Query.syncExports' => fn (mixed $root, array $args): array => $this->exports($args),
                'Mutation.addSyncFeed' => fn (mixed $root, array $args): array => $this->addFeed(self::input($args)),
                'Mutation.updateSyncSource' => fn (mixed $root, array $args): array => $this->update(
                    self::input($args),
                ),
                'Mutation.deleteSyncFeed' => fn (mixed $root, array $args): array => $this->delete(self::id($args)),
                'Mutation.chooseSyncReleaseName' => fn (mixed $root, array $args): array => $this->chooseName(
                    self::input($args),
                ),
                'Mutation.chooseSyncMangaSeries' => fn (mixed $root, array $args): array => $this->chooseSeries(
                    self::input($args),
                ),
                'Mutation.fetchSyncSource' => fn (mixed $root, array $args): array => $this->fetch(self::id($args)),
            ],
        );
    }

    /**
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    private function releases(array $args): array
    {
        $calendar = $this->pipelines->run(ListReleases::class, new Region(self::string($args, 'region')));
        if ($calendar instanceof BrokenPipe) {
            throw new RuntimeException('Calendar unavailable', 0, $calendar->exception);
        }
        $from = self::day($args, 'from');
        $through = self::day($args, 'through');
        $films = array_values(array_filter($calendar->films, static fn (array $film): bool =>
            $film['day'] >= $from && ($through === '' || $film['day'] <= $through)));
        $offset = self::offset($args);
        $nodes = array_slice($films, $offset, self::first($args));
        $end = $offset + count($nodes);

        return [
            'nodes' => $nodes,
            'source' => $this->source($calendar->sourceId),
            'totalCount' => count($films),
            'missingIds' => count(array_filter($films, static fn (array $film): bool => $film['imdbId'] === null)),
            'refreshedAt' => self::time($calendar->refreshedAt),
            'failed' => $calendar->failed,
            'stale' => $calendar->stale,
            'pageInfo' => [
                'hasNextPage' => $end < count($films),
                'endCursor' => $nodes === [] ? null : base64_encode((string) $end),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function upcomingAnime(array $args): array
    {
        $upcoming = $this->pipelines->run(ListUpcomingAnime::class, new UpcomingAnimeQuery(
            self::day($args, 'from'),
            self::day($args, 'through'),
            match ($args['list'] ?? null) {
                'WATCHING' => AnimeListStatus::Watching,
                'PLANNED' => AnimeListStatus::Planned,
                default => null,
            },
        ));
        if ($upcoming instanceof BrokenPipe) {
            throw new RuntimeException('The anime could not be read', 0, $upcoming->exception);
        }
        $offset = self::offset($args);
        $nodes = array_slice($upcoming->anime, $offset, self::first($args));
        $end = $offset + count($nodes);

        return [
            'nodes' => array_map(self::animeFields(...), $nodes),
            'totalCount' => count($upcoming->anime),
            'source' => $this->source(MyAnimeList::SOURCE_ID),
            'pageInfo' => [
                'hasNextPage' => $end < count($upcoming->anime),
                'endCursor' => $nodes === [] ? null : base64_encode((string) $end),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function unmatchedAnime(): array
    {
        $unmatched = $this->pipelines->run(ListUnmatchedAnime::class, new UnmatchedAnimeQuery());

        return $unmatched instanceof BrokenPipe
            ? throw new RuntimeException('The anime could not be read', 0, $unmatched->exception)
            : ['anime' => array_map(self::animeFields(...), $unmatched->anime), 'releaseNames' => $unmatched->names];
    }

    /** @return list<array<string, mixed>> */
    private function waitedMovies(): array
    {
        $waited = $this->pipelines->run(ListWaitedMovies::class, new WaitedMoviesQuery());
        if ($waited instanceof BrokenPipe) {
            throw new RuntimeException('The movies could not be read', 0, $waited->exception);
        }

        return array_map(static fn (WaitedMovie $movie): array => [
            'imdbId' => $movie->imdbId,
            'title' => $movie->shownTitle(),
            'originalTitle' => $movie->originalTitle,
            'year' => $movie->year,
            'names' => array_map(static fn (MovieName $name): array => [
                'title' => $name->title,
                'needsYear' => $name->shared,
            ], $movie->lookedForAs()),
            'opensOn' => $movie->opensOn,
            'release' => $movie->release,
            'releaseUrl' => $movie->releaseUrl,
            'trailers' => array_map(static fn (Trailer $trailer): array => [
                'video' => $trailer->video,
                'name' => $trailer->name,
                'language' => $trailer->language,
                'publishedAt' => self::time($trailer->at),
                'url' => $trailer->url(),
            ], array_reverse($movie->trailers->trailers)),
            'url' => $movie->url(),
        ], $waited->movies);
    }

    /** @return list<array<string, mixed>> */
    private function manga(): array
    {
        $reading = $this->pipelines->run(ListManga::class, new MangaQuery());

        return $reading instanceof BrokenPipe
            ? throw new RuntimeException('The manga could not be read', 0, $reading->exception)
            : array_map(self::mangaFields(...), $reading->manga);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function chooseSeries(array $input): array
    {
        $chosen = $this->pipelines->run(ChooseMangaSeries::class, new MangaSeriesChoice(
            (int) self::string($input, 'malId'),
            (int) self::string($input, 'seriesId'),
        ));

        return match (true) {
            $chosen instanceof Manga => ['manga' => self::mangaFields($chosen), 'userErrors' => []],
            $chosen instanceof MangaNotFound => ['manga' => null, 'userErrors' => [[
                'code' => 'NOT_FOUND', 'path' => ['input', 'malId'], 'message' => 'You are not reading such a manga.',
            ]]],
            $chosen instanceof SeriesNotOffered => ['manga' => null, 'userErrors' => [[
                'code' => 'NOT_FOUND', 'path' => ['input', 'seriesId'],
                'message' => 'This is not one of those to choose from.',
            ]]],
            $chosen instanceof BrokenPipe => throw new RuntimeException(
                'The choice could not be kept',
                0,
                $chosen->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function mangaFields(Manga $manga): array
    {
        $series = static fn (MangaSeries $series): array => [
            'id' => (string) $series->id,
            'title' => $series->title,
            'type' => $series->type,
            'year' => $series->year,
            'url' => $series->url,
        ];

        return [
            'malId' => (string) $manga->id,
            'title' => $manga->shownTitle(),
            'originalTitle' => $manga->title,
            'chaptersRead' => $manga->chaptersRead,
            'url' => $manga->url(),
            'series' => $manga->series === null ? null : $series($manga->series),
            'latestRelease' => $manga->latest === null ? null : [
                'chapter' => $manga->latest->chapter,
                'groups' => $manga->latest->groups,
                'addedAt' => self::time($manga->latest->at),
            ],
            'candidates' => array_map($series, $manga->candidates),
            'searchedAt' => $manga->searchedAt === null ? null : self::time($manga->searchedAt),
        ];
    }

    /** @return array<string, mixed> */
    private function teletalWeeks(): array
    {
        return [
            'weeks' => array_map(static fn (TeletalMenu $menu): array => [
                'week' => $menu->week->asString(),
                'dishCount' => count($menu->dishes),
                'days' => $menu->days(),
            ], $this->teletalMenus(new TeletalMenusQuery())),
            'source' => $this->source(Teletal::SOURCE_ID),
        ];
    }

    /** @return list<array<string, mixed>>|null */
    private function teletalMenu(string $week): ?array
    {
        $menu = $this->teletalMenus(new TeletalMenusQuery($week))[0] ?? null;

        return $menu === null ? null : array_map(static fn (TeletalDish $dish): array => [
            'day' => $dish->day,
            'code' => $dish->code,
            'name' => $dish->name,
            'named' => $dish->named,
            'price' => $dish->price,
            'category' => $dish->category,
            'menuName' => $dish->menuName,
            'type' => $dish->type === null ? null : strtoupper($dish->type->value),
        ], $menu->dishes);
    }

    /** @return list<TeletalMenu> */
    private function teletalMenus(TeletalMenusQuery $query): array
    {
        $menus = $this->pipelines->run(ListTeletalMenus::class, $query);

        return $menus instanceof BrokenPipe
            ? throw new RuntimeException("Teletál's menus could not be read", 0, $menus->exception)
            : $menus->menus;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|null
     */
    private function teletalDetails(array $args): ?array
    {
        $details = $this->pipelines->run(ShowTeletalDish::class, new DishQuery(
            self::string($args, 'week'),
            is_int($args['day'] ?? null) ? $args['day'] : 0,
            self::string($args, 'code'),
        ));

        return match (true) {
            $details instanceof TeletalDetails => [
                'kcal' => $details->kcal(),
                'courses' => array_map(self::courseFields(...), $details->courses),
                'problem' => null,
            ],
            $details instanceof FetchProblem => ['kcal' => null, 'courses' => [], 'problem' => $details->message],
            $details instanceof TeletalDishNotFound => null,
            $details instanceof BrokenPipe => throw new RuntimeException(
                'The dish could not be read',
                0,
                $details->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function courseFields(TeletalCourse $course): array
    {
        return [
            'name' => $course->name,
            'kcal' => $course->kcal,
            'kind' => $course->kind === null ? null : strtoupper($course->kind->value),
            'photo' => $course->photo,
            'allergens' => $course->allergens === null ? null : array_map(
                static fn (Allergen $allergen): string => strtoupper($allergen->value),
                $course->allergens,
            ),
            'ingredients' => $course->ingredients,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function chooseName(array $input): array
    {
        $chosen = $this->pipelines->run(ChooseReleaseName::class, new ReleaseNameChoice(
            (int) self::string($input, 'malId'),
            self::string($input, 'releaseName'),
        ));

        return match (true) {
            $chosen instanceof Anime => ['anime' => self::animeFields($chosen), 'userErrors' => []],
            $chosen instanceof AnimeNotFound => ['anime' => null, 'userErrors' => [[
                'code' => 'NOT_FOUND', 'path' => ['input', 'malId'], 'message' => 'There is no such anime.',
            ]]],
            $chosen instanceof ReleaseNameNotSeen => ['anime' => null, 'userErrors' => [[
                'code' => 'NOT_FOUND', 'path' => ['input', 'releaseName'],
                'message' => 'Nothing was uploaded under this name lately.',
            ]]],
            $chosen instanceof BrokenPipe => throw new RuntimeException(
                'The name could not be kept',
                0,
                $chosen->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function animeFields(Anime $anime): array
    {
        return [
            'malId' => (string) $anime->id,
            'title' => $anime->shownTitle(),
            'originalTitle' => $anime->title,
            'format' => $anime->format,
            'startsOn' => $anime->startsOn,
            'list' => match ($anime->list) {
                AnimeListStatus::Watching => 'WATCHING',
                AnimeListStatus::Planned => 'PLANNED',
                null => null,
            },
            'url' => $anime->url(),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function sources(array $args): array
    {
        $page = $this->pipelines->run(ListSources::class, new SourcesQuery(self::first($args), self::after($args)));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The sources could not be read', 0, $page->exception);
        }

        return self::connection(
            array_map(self::listedSource(...), $page->sources),
            $page->hasNextPage,
            $page->totalCount,
        );
    }

    /** @return array<string, mixed>|null */
    private function source(string $id): ?array
    {
        $source = $this->pipelines->run(ShowSource::class, new ById($id));

        return match (true) {
            $source instanceof ListedSource => self::listedSource($source),
            $source instanceof SourceNotFound => null,
            $source instanceof BrokenPipe => throw new RuntimeException(
                'The source could not be read',
                0,
                $source->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function items(array $args, bool $youtube = false): array
    {
        $since = null;
        if (is_string($args['since'] ?? null)) {
            try {
                $since = new SafeDateTimeImmutable($args['since']);
            } catch (Exception) {
                throw new UserError('since is no point in time: ISO 8601, for example 2026-12-16T08:00:00.000Z');
            }
        }
        $page = $this->pipelines->run(ListItems::class, new ItemsQuery(
            self::first($args),
            self::after($args),
            $youtube ? 'youtube' : (is_string($args['source'] ?? null) ? $args['source'] : null),
            $since,
            $youtube ? $this->clock->now()->modify($since === null ? '-168 hours' : '-672 hours') : null,
            is_string($args['channel'] ?? null) ? $args['channel'] : null,
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The items could not be read', 0, $page->exception);
        }

        return self::connection(array_map(self::itemFields(...), $page->items), $page->hasNextPage, $page->totalCount);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function exports(array $args): array
    {
        $page = $this->pipelines->run(ListExports::class, new ExportsQuery(
            self::first($args),
            self::after($args),
            is_string($args['source'] ?? null) ? $args['source'] : null,
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The exports could not be read', 0, $page->exception);
        }

        return self::connection(
            array_map(self::exportFields(...), $page->exports),
            $page->hasNextPage,
            $page->totalCount,
        );
    }

    /** @return array<string, mixed>|null */
    private function item(string $id): ?array
    {
        $item = $this->pipelines->run(ShowItem::class, new ById($id));

        return match (true) {
            $item instanceof Item => self::itemFields($item),
            $item instanceof ItemNotFound => null,
            $item instanceof BrokenPipe => throw new RuntimeException(
                'The item could not be read',
                0,
                $item->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function addFeed(array $input): array
    {
        $source = $this->pipelines->run(AddFeed::class, new NewFeed(
            self::string($input, 'name'),
            self::string($input, 'url'),
            self::itemLink($input) ?? ItemLink::Link,
            is_int($input['fetchEverySeconds'] ?? null) ? $input['fetchEverySeconds'] : 1800,
            is_int($input['keep'] ?? null) ? $input['keep'] : 200,
        ));

        return match (true) {
            $source instanceof Source => ['source' => $this->source($source->id), 'userErrors' => []],
            $source instanceof BrokenPipe => throw new RuntimeException(
                'The feed could not be added',
                0,
                $source->exception,
            ),
            default => ['source' => null, 'userErrors' => [self::userError($source, 'url')]],
        };
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function update(array $input): array
    {
        if (($input['id'] ?? null) === YouTube::SOURCE_ID && ($input['enabled'] ?? null) === true) {
            $current = $this->source(YouTube::SOURCE_ID);
            if (!is_array($current['youtubeStatus'] ?? null) || !isset($current['youtubeStatus']['identity'])) {
                return ['source' => null, 'userErrors' => [[
                    'code' => 'VERIFY_YOUTUBE', 'path' => ['input', 'enabled'],
                    'message' => 'Use Fetch now to verify the YouTube account first.',
                ]]];
            }
        }
        $source = $this->pipelines->run(ChangeSource::class, new SourceChanges(
            self::string($input, 'id'),
            is_bool($input['enabled'] ?? null) ? $input['enabled'] : null,
            is_int($input['fetchEverySeconds'] ?? null) ? $input['fetchEverySeconds'] : null,
            is_int($input['keep'] ?? null) ? $input['keep'] : null,
            is_string($input['feedUrl'] ?? null) ? $input['feedUrl'] : null,
            self::itemLink($input),
        ));

        return match (true) {
            $source instanceof Source => ['source' => $this->source($source->id), 'userErrors' => []],
            $source instanceof BrokenPipe => throw new RuntimeException(
                'The source could not be changed',
                0,
                $source->exception,
            ),
            $source instanceof NotAFeed => [
                'source' => null,
                'userErrors' => [self::notAFeed($source, ['input', 'feedUrl'])],
            ],
            default => ['source' => null, 'userErrors' => [self::userError($source, 'feedUrl')]],
        };
    }

    /** @return array<string, mixed> */
    private function delete(string $id): array
    {
        $source = $this->pipelines->run(DeleteFeed::class, new ById($id));

        return match (true) {
            $source instanceof Source => [
                'source' => self::listedSource(new ListedSource($source, 0, null)),
                'userErrors' => [],
            ],
            $source instanceof SourceNotFound => ['source' => null, 'userErrors' => [self::notFound(['id'])]],
            $source instanceof NotAFeed => ['source' => null, 'userErrors' => [self::notAFeed($source, ['id'])]],
            $source instanceof BrokenPipe => throw new RuntimeException(
                'The feed could not be deleted',
                0,
                $source->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private function fetch(string $id): array
    {
        $shown = $this->pipelines->run(ShowSource::class, new ById($id));
        if ($shown instanceof BrokenPipe) {
            throw new RuntimeException('The source could not be read', 0, $shown->exception);
        }
        if (
            $shown instanceof ListedSource
            && ($shown->source->kind->givesExports() || in_array(
                $shown->source->kind,
                [SourceKind::Discovery, SourceKind::Tmdb, SourceKind::YouTube, SourceKind::HuCinema, SourceKind::Anime,
                    SourceKind::Movies, SourceKind::Manga, SourceKind::Teletal],
                true,
            ))
        ) {
            $asked = $this->pipelines->run(AskFetch::class, new ById($id));
            if ($asked instanceof BrokenPipe) {
                throw new RuntimeException('The fetch could not be asked for', 0, $asked->exception);
            }

            return self::fetched($this->source($id), [], [], false, null, true, []);
        }
        $fetched = $this->pipelines->run(FetchSource::class, new ById($id));

        return match (true) {
            $fetched instanceof Fetched => self::fetched(
                $this->source($fetched->source->id),
                array_map(self::itemFields(...), $fetched->newItems),
                array_map(self::exportFields(...), $fetched->newExports),
                $fetched->announced && ($fetched->newItems !== [] || $fetched->newExports !== []),
                $fetched->problem === null ? null : self::problem($fetched->problem),
                false,
                [],
            ),
            $fetched instanceof SourceNotFound => self::fetched(
                null,
                [],
                [],
                false,
                null,
                false,
                [self::notFound(['id'])],
            ),
            $fetched instanceof BrokenPipe => throw new RuntimeException(
                'The source could not be fetched',
                0,
                $fetched->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed>|null $source
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $exports
     * @param array<string, string>|null $problem
     * @param list<array{path: list<string>, code: string, message: string}> $userErrors
     * @return array<string, mixed>
     */
    private static function fetched(
        ?array $source,
        array $items,
        array $exports,
        bool $announced,
        ?array $problem,
        bool $queued,
        array $userErrors,
    ): array {
        return [
            'source' => $source,
            'newItems' => $items,
            'newExports' => $exports,
            'announced' => $announced,
            'queued' => $queued,
            'problem' => $problem,
            'userErrors' => $userErrors,
        ];
    }

    /**
     * A refused value as a user error; `$urlField` names the input's URL field (`url` when adding,
     * `feedUrl` when changing).
     *
     * @return array{path: list<string>, code: string, message: string}
     */
    private static function userError(
        InvalidSourceName|InvalidFeedUrl|InvalidFetchInterval|InvalidKeepCount|SourceNameTaken|SourceNotFound $error,
        string $urlField,
    ): array {
        return match (true) {
            $error instanceof InvalidSourceName => [
                'path' => ['input', 'name'],
                'code' => 'INVALID_NAME',
                'message' => "A source's name is lowercase letters and digits, starting with a letter, at most 30"
                    . ' characters.',
            ],
            $error instanceof InvalidFeedUrl => [
                'path' => ['input', $urlField],
                'code' => 'INVALID_URL',
                'message' => $error->needsConnection
                    ? 'Use the built-in nCore source and enter the RSS passkey in Connections.'
                    : "A feed's URL is an http or https URL, at most 2000 characters.",
            ],
            $error instanceof InvalidFetchInterval => [
                'path' => ['input', 'fetchEverySeconds'],
                'code' => 'INVALID_FETCH_INTERVAL',
                'message' => 'A source is fetched every 300 to 604800 seconds (5 minutes to 7 days).',
            ],
            $error instanceof InvalidKeepCount => [
                'path' => ['input', 'keep'],
                'code' => 'INVALID_KEEP',
                'message' => 'A source keeps 1 to 1000 items.',
            ],
            $error instanceof SourceNameTaken => [
                'path' => ['input', 'name'],
                'code' => 'NAME_TAKEN',
                'message' => "A source named {$error->name->asString()} exists already.",
            ],
            $error instanceof SourceNotFound => self::notFound(['input', 'id']),
        };
    }

    /**
     * @param list<string> $path
     * @return array{path: list<string>, code: string, message: string}
     */
    private static function notAFeed(NotAFeed $error, array $path): array
    {
        return [
            'path' => $path,
            'code' => 'NOT_A_FEED',
            'message' => "{$error->name->asString()} is no feed: it has no feed URL and is not deleted (switch it off"
                . ' instead).',
        ];
    }

    /**
     * @param list<string> $path
     * @return array{path: list<string>, code: string, message: string}
     */
    private static function notFound(array $path): array
    {
        return ['path' => $path, 'code' => 'NOT_FOUND', 'message' => 'No source with this id.'];
    }

    /** @return array<string, mixed> */
    private static function listedSource(ListedSource $listed): array
    {
        $source = $listed->source;
        $status = $source->status;

        return [
            'id' => $source->id,
            'name' => $source->name->asString(),
            'kind' => strtoupper($source->kind->value),
            'enabled' => $source->enabled,
            'fetchEverySeconds' => $source->interval->seconds(),
            'keep' => $source->keep->count(),
            'feedUrl' => $source->feedUrl?->asString(),
            'itemLink' => strtoupper($source->itemLink->value),
            'announcing' => $source->announcing,
            'createdAt' => self::time($source->createdAt),
            'status' => [
                'lastFetchAt' => self::time($status->lastFetchAt),
                'lastSuccessAt' => self::time($status->lastSuccessAt),
                'failingSince' => self::time($status->failingSince),
                'lastProblem' => $status->lastProblem === null ? null : self::problem($status->lastProblem),
            ],
            'itemCount' => $listed->itemCount,
            'newestItemAt' => self::time($listed->newestItemAt),
            'connection' => $source->kind->connection(),
            'givesExports' => $source->kind->givesExports(),
            'fetchAsked' => $source->fetchAsked,
            'youtubeStatus' => $source->kind === SourceKind::YouTube ? self::youtube($source) : null,
            'discoveryStats' => $source->kind === SourceKind::Discovery && $source->announcing
                ? $source->state : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function youtube(Source $source): array
    {
        $state = $source->state;
        $channels = [];
        foreach ($state as $key => $value) {
            if (str_starts_with($key, 'sub:')) {
                $channels[] = ['id' => substr($key, 4), 'name' => $value];
            }
        }
        return [
            'identity' => $state['identity'] ?? null,
            'name' => $state['name'] ?? null,
            'count' => $state['count'] ?? 0,
            'incomplete' => $state['incomplete'] ?? 0,
            'interval' => $state['interval'] ?? $source->interval->seconds(),
            'channels' => $channels,
            'refreshedAt' => isset($state['refreshed'])
                ? self::time(new SafeDateTimeImmutable('@' . $state['refreshed'])) : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function itemFields(Item $item): array
    {
        $fields = [];
        foreach ($item->fields as $name => $values) {
            $fields[] = ['name' => $name, 'values' => $values];
        }

        return [
            'id' => $item->id,
            'source' => $item->source->asString(),
            'sourceItemId' => $item->sourceItemId,
            'title' => $item->title,
            'url' => $item->url,
            'publishedAt' => self::time($item->publishedAt),
            'firstSeenAt' => self::time($item->firstSeenAt),
            'fields' => $fields,
        ];
    }

    /** @return array<string, mixed> */
    private static function exportFields(Export $export): array
    {
        return [
            'id' => $export->id,
            'source' => $export->source->asString(),
            'export' => $export->name,
            'fileId' => $export->file->id,
            'path' => $export->file->path,
            'rows' => $export->rows,
            'receivedAt' => self::time($export->receivedAt),
        ];
    }

    /** @return array<string, string> */
    private static function problem(Problem $problem): array
    {
        return [
            'at' => self::time($problem->at),
            'message' => $problem->message,
            'whatToDo' => $problem->whatToDo,
        ];
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return array<string, mixed>
     */
    private static function connection(array $nodes, bool $hasNextPage, int $totalCount): array
    {
        $last = $nodes === [] ? null : $nodes[array_key_last($nodes)];

        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $hasNextPage,
                'endCursor' => is_string($last['id'] ?? null) ? Connection::encodeCursor($last['id']) : null,
            ],
            'totalCount' => $totalCount,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return int<1, 100>
     */
    private static function first(array $args): int
    {
        return max(1, min(100, Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null)));
    }

    /** @param array<string, mixed> $args */
    private static function after(array $args): ?string
    {
        return Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null);
    }

    /**
     * The input's item link (`LINK`, `GUID`), or null when it gives none.
     *
     * @param array<string, mixed> $input
     */
    private static function itemLink(array $input): ?ItemLink
    {
        $value = $input['itemLink'] ?? null;

        return is_string($value) ? ItemLink::tryFrom(strtolower($value)) : null;
    }

    /**
     * A day, YYYY-MM-DD, or an empty text when none is given.
     *
     * @param array<string, mixed> $args
     */
    private static function day(array $args, string $name): string
    {
        $date = self::string($args, $name);
        if (
            $date !== '' && (strlen($date) !== 10
            || preg_match('/^\d{4}-\d\d-\d\d$/', $date) !== 1
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8), (int) substr($date, 0, 4)))
        ) {
            throw new UserError('Expected a calendar date (YYYY-MM-DD).');
        }

        return $date;
    }

    /**
     * Where a calendar's page starts: its cursor is the place in the list.
     *
     * @param array<string, mixed> $args
     */
    private static function offset(array $args): int
    {
        $cursor = self::string($args, 'after');
        try {
            return $cursor === '' ? 0 : max(0, (int) base64_decode($cursor, true));
        } catch (Exception) {
            throw new UserError('Invalid calendar cursor.');
        }
    }

    /** @param array<string, mixed> $args */
    private static function id(array $args): string
    {
        return self::string($args, 'id');
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private static function input(array $args): array
    {
        $input = $args['input'] ?? null;
        if (!is_array($input)) {
            return [];
        }
        $named = [];
        foreach ($input as $name => $value) {
            $named[(string) $name] = $value;
        }

        return $named;
    }

    /** @param array<string, mixed> $values */
    private static function string(array $values, string $name): string
    {
        return is_string($values[$name] ?? null) ? $values[$name] : '';
    }

    /** @return ($time is null ? null : string) */
    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
