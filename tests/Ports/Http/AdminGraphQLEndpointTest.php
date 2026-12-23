<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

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
use App\Application\ListExports\ReadModel\ExportPage;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\ListItems\ReadModel\ItemPage;
use App\Application\ListManga\Data\MangaBeingRead;
use App\Application\ListManga\ListManga;
use App\Application\ListReleases\ListReleases;
use App\Application\ListReleases\Region;
use App\Application\ListSources\Data\SourcesQuery;
use App\Application\ListSources\ListSources;
use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\ListSources\ReadModel\SourcePage;
use App\Application\ListTeletalMenus\Data\TeletalMenus;
use App\Application\ListTeletalMenus\Data\TeletalMenusQuery;
use App\Application\ListTeletalMenus\ListTeletalMenus;
use App\Application\ListUnmatchedAnime\Data\UnmatchedAnime;
use App\Application\ListUnmatchedAnime\ListUnmatchedAnime;
use App\Application\ListUpcomingAnime\Data\UpcomingAnime;
use App\Application\ListUpcomingAnime\Data\UpcomingAnimeQuery;
use App\Application\ListUpcomingAnime\ListUpcomingAnime;
use App\Application\ListWaitedMovies\Data\MoviesWaitedFor;
use App\Application\ListWaitedMovies\ListWaitedMovies;
use App\Application\Shared\ById;
use App\Application\ShowItem\ShowItem;
use App\Application\ShowSource\ShowSource;
use App\Application\ShowTeletalDish\Data\DishQuery;
use App\Application\ShowTeletalDish\ShowTeletalDish;
use App\Domain\Allergen;
use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\Calendar;
use App\Domain\Export;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\FetchProblem;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\InvalidSourceName;
use App\Domain\Item;
use App\Domain\ItemLink;
use App\Domain\ItemNotFound;
use App\Domain\KeepCount;
use App\Domain\Manga;
use App\Domain\MangaRelease;
use App\Domain\MangaSeries;
use App\Domain\MovieName;
use App\Domain\NotAFeed;
use App\Domain\Problem;
use App\Domain\SavedFile;
use App\Domain\SeenTrailers;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceName;
use App\Domain\SourceNameTaken;
use App\Domain\SourceNotFound;
use App\Domain\SourceStatus;
use App\Domain\TeletalCourse;
use App\Domain\TeletalCourseKind;
use App\Domain\TeletalDetails;
use App\Domain\TeletalDish;
use App\Domain\TeletalDishNotFound;
use App\Domain\TeletalDishType;
use App\Domain\TeletalMenu;
use App\Domain\TeletalWeek;
use App\Domain\Trailer;
use App\Domain\WaitedMovie;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

use function Safe\json_encode;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the GraphQL request read, the arguments made into the use cases'
 * commands, and each result and error answered in GraphQL's shape (user errors, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    private const string ID = '01a27107-56df-7b9b-a174-24084c7e6578';
    private const string ITEM = '01a27108-0000-7000-8000-000000000001';

    public function testASourceIsAnsweredWithItsStatus(): void
    {
        $show = StandIn::giving(new ListedSource(self::source(), 12, new DateTimeImmutable('2026-12-16T09:00:00Z')));

        $answer = self::send(self::query(
            'query($id: ID!) { syncSource(id: $id) { id name kind enabled fetchEverySeconds keep feedUrl announcing'
            . ' createdAt itemCount newestItemAt status { lastFetchAt lastSuccessAt failingSince'
            . ' lastProblem { at message whatToDo } } } }',
            ['id' => self::ID],
        ), [ShowSource::class => $show]);

        self::assertEquals(new ById(self::ID), $show->received());
        self::assertSame(['data' => ['syncSource' => [
            'id' => self::ID,
            'name' => 'telex',
            'kind' => 'FEED',
            'enabled' => true,
            'fetchEverySeconds' => 1800,
            'keep' => 200,
            'feedUrl' => 'https://telex.hu/rss',
            'announcing' => true,
            'createdAt' => '2026-12-16T08:00:00.000Z',
            'itemCount' => 12,
            'newestItemAt' => '2026-12-16T09:00:00.000Z',
            'status' => [
                'lastFetchAt' => '2026-12-16T10:00:00.000Z',
                'lastSuccessAt' => '2026-12-16T09:00:00.000Z',
                'failingSince' => '2026-12-16T10:00:00.000Z',
                'lastProblem' => [
                    'at' => '2026-12-16T10:00:00.000Z',
                    'message' => 'The site answered HTTP 503',
                    'whatToDo' => 'Nothing, if it passes: the next fetch tries again.',
                ],
            ],
        ]]], Responses::json($answer));
    }

    public function testASourceNotFoundIsNull(): void
    {
        $answer = self::send(
            self::query('{ syncSource(id: "' . self::ID . '") { id } }'),
            [ShowSource::class => StandIn::giving(new SourceNotFound(self::ID))],
        );

        self::assertSame(['data' => ['syncSource' => null]], Responses::json($answer));
    }

    public function testSourcesAreAConnectionWithItsCursor(): void
    {
        $list = StandIn::giving(new SourcePage([new ListedSource(self::source(), 0, null)], true, 3));

        $answer = self::send(
            self::query(
                '{ syncSources(first: 1, after: "MDFhMjcxMDgtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAw") '
                . '{ nodes { name } pageInfo { hasNextPage endCursor } totalCount } }',
            ),
            [ListSources::class => $list],
        );

        self::assertEquals(new SourcesQuery(1, '01a27108-0000-7000-8000-000000000000'), $list->received());
        self::assertSame(['data' => ['syncSources' => [
            'nodes' => [['name' => 'telex']],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'MDFhMjcxMDctNTZkZi03YjliLWExNzQtMjQwODRjN2U2NTc4'],
            'totalCount' => 3,
        ]]], Responses::json($answer));
    }

    public function testCalendarPagesWithinInclusiveRegionalDates(): void
    {
        $list = StandIn::giving(new Calendar([
            ['day' => '2026-12-30', 'imdbId' => null],
            ['day' => '2026-12-31', 'imdbId' => 'tt1'],
            ['day' => '2027-01-01', 'imdbId' => null],
            ['day' => '2027-01-02', 'imdbId' => 'tt2'],
        ], new DateTimeImmutable(), false, false, self::ITEM));
        $answer = self::send(self::query(
            '{ syncReleases(region: US, from: "2026-12-31", through: "2027-01-01", first: 1, after: "MQ==")'
            . ' { nodes { day } totalCount missingIds pageInfo { hasNextPage endCursor } } }',
        ), [
            ListReleases::class => $list,
            ShowSource::class => StandIn::giving(new ListedSource(self::source(), 0, null)),
        ]);

        self::assertEquals(new Region('US'), $list->received());
        self::assertSame(['data' => ['syncReleases' => [
            'nodes' => [['day' => '2027-01-01']], 'totalCount' => 2, 'missingIds' => 1,
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => 'Mg=='],
        ]]], Responses::json($answer));
    }

    public function testUpcomingAnimeArePagedWithTheirDates(): void
    {
        $list = StandIn::giving(new UpcomingAnime([
            self::anime(1, null, null),
            self::anime(7, 'Harbor Stars', AnimeListStatus::Planned),
            self::anime(8, null, null),
        ]));
        $answer = self::send(self::query(
            '{ syncUpcomingAnime(from: "2026-12-23", through: "2027-01-22", list: PLANNED, first: 1, after: "MQ==")'
            . ' { nodes { malId title originalTitle format startsOn list url } totalCount source { name }'
            . ' pageInfo { hasNextPage endCursor } } }',
        ), [
            ListUpcomingAnime::class => $list,
            ShowSource::class => StandIn::giving(new ListedSource(self::source(), 0, null)),
        ]);

        self::assertEquals(
            new UpcomingAnimeQuery('2026-12-23', '2027-01-22', AnimeListStatus::Planned),
            $list->received(),
        );
        self::assertSame(['data' => ['syncUpcomingAnime' => [
            'nodes' => [[
                'malId' => '7', 'title' => 'Harbor Stars', 'originalTitle' => 'Hoshi no Minato', 'format' => 'tv',
                'startsOn' => '2027-01', 'list' => 'PLANNED', 'url' => 'https://myanimelist.net/anime/7',
            ]],
            'totalCount' => 3, 'source' => ['name' => 'telex'],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'Mg=='],
        ]]], Responses::json($answer));
    }

    public function testAnimeNotFoundComeWithTheNamesToChooseFrom(): void
    {
        $answer = self::send(self::query('{ syncUnmatchedAnime { anime { malId list } releaseNames } }'), [
            ListUnmatchedAnime::class => StandIn::giving(
                new UnmatchedAnime([self::anime(7, null, AnimeListStatus::Watching)], ['Starport']),
            ),
        ]);

        self::assertSame(['data' => ['syncUnmatchedAnime' => [
            'anime' => [['malId' => '7', 'list' => 'WATCHING']], 'releaseNames' => ['Starport'],
        ]]], Responses::json($answer));
    }

    public function testTheMoviesWaitedForComeWithTheTitlesLookedFor(): void
    {
        $answer = self::send(self::query('{ syncWaitedMovies { imdbId title originalTitle year'
            . ' names { title needsYear } opensOn release releaseUrl url'
            . ' trailers { video name language publishedAt url } } }'), [
            ListWaitedMovies::class => StandIn::giving(new MoviesWaitedFor([new WaitedMovie(
                'tt9000001',
                'Paper Kites',
                'Paper Kites',
                2026,
                'Papírsárkányok',
                [new MovieName('Papírsárkányok', false)],
                opensOn: '2027-01-07',
                release: 'Papírsárkányok 1080p',
                releaseUrl: 'https://ncore.example/1',
                trailers: new SeenTrailers([
                    new Trailer('made-up-001', 'Trailer', 'en', new DateTimeImmutable('2026-11-01T14:00:00Z'), false),
                    new Trailer('made-up-002', 'Előzetes', 'hu', new DateTimeImmutable('2026-11-02T14:00:00Z'), true),
                ]),
            )])),
        ]);

        self::assertSame(['data' => ['syncWaitedMovies' => [[
            'imdbId' => 'tt9000001', 'title' => 'Papírsárkányok', 'originalTitle' => 'Paper Kites', 'year' => 2026,
            'names' => [
                ['title' => 'Papírsárkányok', 'needsYear' => false],
                ['title' => 'Paper Kites', 'needsYear' => true],
            ],
            'opensOn' => '2027-01-07', 'release' => 'Papírsárkányok 1080p',
            'releaseUrl' => 'https://ncore.example/1', 'url' => 'https://www.imdb.com/title/tt9000001/',
            'trailers' => [
                ['video' => 'made-up-002', 'name' => 'Előzetes', 'language' => 'hu',
                    'publishedAt' => '2026-11-02T14:00:00.000Z',
                    'url' => 'https://www.youtube.com/watch?v=made-up-002'],
                ['video' => 'made-up-001', 'name' => 'Trailer', 'language' => 'en',
                    'publishedAt' => '2026-11-01T14:00:00.000Z',
                    'url' => 'https://www.youtube.com/watch?v=made-up-001'],
            ],
        ]]]], Responses::json($answer));
    }

    public function testTheMangaBeingReadComeWithWhatWasFound(): void
    {
        $answer = self::send(self::query('{ syncManga { malId title originalTitle chaptersRead url'
            . ' series { id title type year url } latestRelease { chapter groups addedAt }'
            . ' candidates { id } searchedAt } }'), [
            ListManga::class => StandIn::giving(new MangaBeingRead([self::manga()])),
        ]);

        self::assertSame(['data' => ['syncManga' => [[
            'malId' => '7', 'title' => 'Iron Garden', 'originalTitle' => 'Tetsu no Niwa', 'chaptersRead' => 40,
            'url' => 'https://myanimelist.net/manga/7',
            'series' => ['id' => '32357730076', 'title' => 'Iron Garden', 'type' => 'Manhwa', 'year' => 2022,
                'url' => 'https://www.mangaupdates.com/a'],
            'latestRelease' => ['chapter' => '53b', 'groups' => ['Example Scans'],
                'addedAt' => '2026-12-22T10:00:00.000Z'],
            'candidates' => [], 'searchedAt' => '2026-12-20T10:00:00.000Z',
        ]]]], Responses::json($answer));
    }

    /** @return iterable<string, array{Manga|MangaNotFound|SeriesNotOffered, ?array{malId: string}, list<mixed>}> */
    public static function seriesChoices(): iterable
    {
        yield 'kept' => [self::manga(), ['malId' => '7'], []];
        yield 'no such manga' => [new MangaNotFound(7), null, [['code' => 'NOT_FOUND', 'path' => ['input', 'malId']]]];
        yield 'not offered' => [
            new SeriesNotOffered(32357730076),
            null,
            [['code' => 'NOT_FOUND', 'path' => ['input', 'seriesId']]],
        ];
    }

    /**
     * @param ?array{malId: string} $manga
     * @param list<mixed> $errors
     */
    #[DataProvider('seriesChoices')]
    public function testASeriesIsChosen(
        Manga|MangaNotFound|SeriesNotOffered $result,
        ?array $manga,
        array $errors,
    ): void {
        $choose = StandIn::giving($result);
        $answer = self::send(self::query('mutation { chooseSyncMangaSeries('
            . 'input: {malId: "7", seriesId: "32357730076"}) { manga { malId } userErrors { code path } } }'), [
            ChooseMangaSeries::class => $choose,
        ]);

        self::assertEquals(new MangaSeriesChoice(7, 32357730076), $choose->received());
        self::assertSame(
            ['data' => ['chooseSyncMangaSeries' => ['manga' => $manga, 'userErrors' => $errors]]],
            Responses::json($answer),
        );
    }

    private static function manga(): Manga
    {
        return new Manga(
            7,
            'Tetsu no Niwa',
            'Iron Garden',
            ['Tetsu no Niwa', 'Iron Garden'],
            'manhwa',
            2022,
            40,
            new MangaSeries(
                32357730076,
                'Iron Garden',
                'Iron Garden',
                'Manhwa',
                2022,
                'https://www.mangaupdates.com/a',
            ),
            [],
            new DateTimeImmutable('2026-12-20T10:00:00Z'),
            new MangaRelease(9, '53b', ['Example Scans'], new DateTimeImmutable('2026-12-22T10:00:00Z')),
        );
    }

    /** @return iterable<string, array{Anime|AnimeNotFound|ReleaseNameNotSeen, ?array{malId: string}, list<mixed>}> */
    public static function choices(): iterable
    {
        yield 'kept' => [self::anime(7, null, null), ['malId' => '7'], []];
        yield 'no such anime' => [new AnimeNotFound(7), null, [['code' => 'NOT_FOUND', 'path' => ['input', 'malId']]]];
        yield 'no such name' => [
            new ReleaseNameNotSeen('Starport'),
            null,
            [['code' => 'NOT_FOUND', 'path' => ['input', 'releaseName']]],
        ];
    }

    /**
     * @param ?array{malId: string} $anime
     * @param list<mixed> $errors
     */
    #[DataProvider('choices')]
    public function testANameIsChosen(
        Anime|AnimeNotFound|ReleaseNameNotSeen $result,
        ?array $anime,
        array $errors,
    ): void {
        $choose = StandIn::giving($result);
        $answer = self::send(self::query(
            'mutation { chooseSyncReleaseName(input: { malId: "7", releaseName: "Starport" })'
            . ' { anime { malId } userErrors { code path } } }',
        ), [ChooseReleaseName::class => $choose]);

        self::assertEquals(new ReleaseNameChoice(7, 'Starport'), $choose->received());
        self::assertSame(
            ['data' => ['chooseSyncReleaseName' => ['anime' => $anime, 'userErrors' => $errors]]],
            Responses::json($answer),
        );
    }

    private static function anime(int $id, ?string $english, ?AnimeListStatus $list): Anime
    {
        return new Anime($id, 'Hoshi no Minato', $english, [], 'tv', '2027-01', null, false, $list);
    }

    public function testTheWeeksOfTeletalAndTheMenuOfOneAreAnswered(): void
    {
        $list = StandIn::giving(new TeletalMenus([new TeletalMenu(new TeletalWeek(2027, 1), 'v1', [
            new TeletalDish(6, 'Q', 'Menu 2', false, 2100, 'Menus', 'Menu 2', null),
            new TeletalDish(1, 'A1', 'Bean soup', true, 900, 'Soups', 'Soups', TeletalDishType::Soup),
            new TeletalDish(1, 'A2', 'Pea soup', true, 950, 'Soups', 'Soups', TeletalDishType::Soup),
        ])]));
        $answer = self::send(self::query(
            '{ syncTeletalWeeks { weeks { week dishCount days } source { name } }'
            . ' syncTeletalMenu(week: "2027-W01") { day code name named price category menuName type } }',
        ), [
            ListTeletalMenus::class => $list,
            ShowSource::class => StandIn::giving(new ListedSource(self::source(), 0, null)),
        ]);

        self::assertEquals(new TeletalMenusQuery('2027-W01'), $list->received());
        self::assertSame(['data' => [
            'syncTeletalWeeks' => [
                'weeks' => [['week' => '2027-W01', 'dishCount' => 3, 'days' => [1, 6]]],
                'source' => ['name' => 'telex'],
            ],
            'syncTeletalMenu' => [
                ['day' => 6, 'code' => 'Q', 'name' => 'Menu 2', 'named' => false, 'price' => 2100,
                    'category' => 'Menus', 'menuName' => 'Menu 2', 'type' => null],
                ['day' => 1, 'code' => 'A1', 'name' => 'Bean soup', 'named' => true, 'price' => 900,
                    'category' => 'Soups', 'menuName' => 'Soups', 'type' => 'SOUP'],
                ['day' => 1, 'code' => 'A2', 'name' => 'Pea soup', 'named' => true, 'price' => 950,
                    'category' => 'Soups', 'menuName' => 'Soups', 'type' => 'SOUP'],
            ],
        ]], Responses::json($answer));
    }

    /** @param array<string, mixed>|null $expected */
    #[DataProvider('dishes')]
    public function testADishOfTeletalIsAnswered(object $result, ?array $expected): void
    {
        $show = StandIn::giving($result);
        $answer = self::send(self::query(
            '{ syncTeletalDetails(week: "2027-W01", day: 1, code: "Q") { kcal problem'
            . ' courses { name kcal kind photo allergens ingredients } } }',
        ), [ShowTeletalDish::class => $show]);

        self::assertEquals(new DishQuery('2027-W01', 1, 'Q'), $show->received());
        self::assertSame(['data' => ['syncTeletalDetails' => $expected]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>|null}> */
    public static function dishes(): iterable
    {
        yield 'its details' => [
            new TeletalDetails([
                new TeletalCourse(
                    'Soup',
                    200.5,
                    TeletalCourseKind::Soup,
                    'https://t.example/a.jpg',
                    [Allergen::Egg],
                    'egg',
                ),
                new TeletalCourse('Rice', 300, null, null, null, null),
            ]),
            ['kcal' => 500.5, 'problem' => null, 'courses' => [
                ['name' => 'Soup', 'kcal' => 200.5, 'kind' => 'SOUP', 'photo' => 'https://t.example/a.jpg',
                    'allergens' => ['EGG'], 'ingredients' => 'egg'],
                ['name' => 'Rice', 'kcal' => 300, 'kind' => null, 'photo' => null, 'allergens' => null,
                    'ingredients' => null],
            ]],
        ];
        yield 'a problem at Teletál' => [
            new FetchProblem('Teletál did not answer', 'Wait.'),
            ['kcal' => null, 'problem' => 'Teletál did not answer', 'courses' => []],
        ];
        yield 'no such dish' => [new TeletalDishNotFound(), null];
    }

    public function testItemsAreFilteredBySourceAndTimeAndAnsweredWithTheirFields(): void
    {
        $list = StandIn::giving(new ItemPage([self::item()], false, 1));

        $answer = self::send(self::query(
            '{ syncItems(source: "telex", since: "2026-12-16T08:00:00.000Z", first: 5) { nodes { id source'
            . ' sourceItemId title url publishedAt firstSeenAt fields { name values } } totalCount } }',
        ), [ListItems::class => $list]);

        self::assertEquals(
            new ItemsQuery(5, null, 'telex', new DateTimeImmutable('2026-12-16T08:00:00.000Z')),
            $list->received(),
        );
        self::assertSame(['data' => ['syncItems' => [
            'nodes' => [[
                'id' => self::ITEM,
                'source' => 'telex',
                'sourceItemId' => 'guid-1',
                'title' => 'Hírek',
                'url' => 'https://telex.hu/1',
                'publishedAt' => null,
                'firstSeenAt' => '2026-12-16T09:00:00.000Z',
                'fields' => [['name' => 'category', 'values' => ['Belföld', 'Sport']]],
            ]],
            'totalCount' => 1,
        ]]], Responses::json($answer));
    }

    public function testASinceThatIsNoTimeIsAnError(): void
    {
        $json = Responses::json(self::send(self::query('{ syncItems(since: "yesterday-ish") { totalCount } }'), [
            ListItems::class => StandIn::giving(new ItemPage([], false, 0)),
        ]));

        self::assertIsArray($json);
        self::assertStringContainsString('since is no point in time', json_encode($json['errors'] ?? null));
    }

    public function testAnItemIsAnsweredOrNull(): void
    {
        $found = self::send(
            self::query('{ syncItem(id: "' . self::ITEM . '") { title } }'),
            [ShowItem::class => StandIn::giving(self::item())],
        );
        $missing = self::send(
            self::query('{ syncItem(id: "' . self::ITEM . '") { title } }'),
            [ShowItem::class => StandIn::giving(new ItemNotFound(self::ITEM))],
        );

        self::assertSame(['data' => ['syncItem' => ['title' => 'Hírek']]], Responses::json($found));
        self::assertSame(['data' => ['syncItem' => null]], Responses::json($missing));
    }

    public function testAFeedIsAddedWithTheDefaultsAndAnsweredAsShown(): void
    {
        $add = StandIn::giving(self::source());

        $answer = self::send(self::query(
            'mutation { addSyncFeed(input: {name: "telex", url: "https://telex.hu/rss"}) '
            . '{ source { id itemCount } userErrors { code } } }',
        ), [
            AddFeed::class => $add,
            ShowSource::class => StandIn::giving(new ListedSource(self::source(), 0, null)),
        ]);

        self::assertEquals(new NewFeed('telex', 'https://telex.hu/rss', ItemLink::Link, 1800, 200), $add->received());
        self::assertSame(['data' => ['addSyncFeed' => [
            'source' => ['id' => self::ID, 'itemCount' => 0],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, list<string>, string}> */
    public static function refusals(): iterable
    {
        yield 'name' => [new InvalidSourceName('Telex'), ['input', 'name'], 'INVALID_NAME'];
        yield 'url' => [new InvalidFeedUrl('ftp://x'), ['input', 'url'], 'INVALID_URL'];
        yield 'interval' => [new InvalidFetchInterval(1), ['input', 'fetchEverySeconds'], 'INVALID_FETCH_INTERVAL'];
        yield 'keep' => [new InvalidKeepCount(0), ['input', 'keep'], 'INVALID_KEEP'];
        yield 'taken' => [new SourceNameTaken(self::telex()), ['input', 'name'], 'NAME_TAKEN'];
    }

    /** @param list<string> $path */
    #[DataProvider('refusals')]
    public function testAFeedRefusedIsAUserError(object $error, array $path, string $code): void
    {
        $json = Responses::json(self::send(self::query(
            'mutation { addSyncFeed(input: {name: "x", url: "y"}) { source { id } userErrors { path code message } } }',
        ), [AddFeed::class => StandIn::giving($error)]));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        $payload = $json['data']['addSyncFeed'] ?? null;
        self::assertIsArray($payload);
        self::assertNull($payload['source']);
        $userError = is_array($payload['userErrors']) ? ($payload['userErrors'][0] ?? null) : null;
        self::assertIsArray($userError);
        self::assertSame($path, $userError['path'] ?? null);
        self::assertSame($code, $userError['code'] ?? null);
    }

    public function testASourceIsChangedWithWhatIsGivenOnly(): void
    {
        $change = StandIn::giving(self::source());

        $answer = self::send(self::query(
            'mutation($id: ID!) { updateSyncSource(input: {id: $id, enabled: false, feedUrl: "https://telex.hu/x"}) '
            . '{ source { id } userErrors { code } } }',
            ['id' => self::ID],
        ), [
            ChangeSource::class => $change,
            ShowSource::class => StandIn::giving(new ListedSource(self::source(), 3, null)),
        ]);

        self::assertEquals(
            new SourceChanges(self::ID, false, null, null, 'https://telex.hu/x'),
            $change->received(),
        );
        self::assertSame(
            ['data' => ['updateSyncSource' => ['source' => ['id' => self::ID], 'userErrors' => []]]],
            Responses::json($answer),
        );
    }

    public function testAChangeRefusedNamesTheField(): void
    {
        $answer = self::send(self::query(
            'mutation { updateSyncSource(input: {id: "' . self::ID . '", feedUrl: "x"}) '
            . '{ source { id } userErrors { path code } } }',
        ), [ChangeSource::class => StandIn::giving(new InvalidFeedUrl('x'))]);

        self::assertSame(['data' => ['updateSyncSource' => [
            'source' => null,
            'userErrors' => [['path' => ['input', 'feedUrl'], 'code' => 'INVALID_URL']],
        ]]], Responses::json($answer));
    }

    public function testAFeedDeletedIsAnswered(): void
    {
        $delete = StandIn::giving(self::source());

        $answer = self::send(
            self::query('mutation { deleteSyncFeed(id: "' . self::ID . '") { source { name } userErrors { code } } }'),
            [DeleteFeed::class => $delete],
        );

        self::assertEquals(new ById(self::ID), $delete->received());
        self::assertSame(
            ['data' => ['deleteSyncFeed' => ['source' => ['name' => 'telex'], 'userErrors' => []]]],
            Responses::json($answer),
        );
    }

    public function testASourceNotFoundIsAUserError(): void
    {
        $answer = self::send(
            self::query(
                'mutation { deleteSyncFeed(id: "' . self::ID . '") { source { name } userErrors { path code } } }',
            ),
            [DeleteFeed::class => StandIn::giving(new SourceNotFound(self::ID))],
        );

        self::assertSame(['data' => ['deleteSyncFeed' => [
            'source' => null,
            'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']],
        ]]], Responses::json($answer));
    }

    public function testAFetchGivesItsNewItemsAndItsProblem(): void
    {
        $problem = new Problem(new DateTimeImmutable('2026-12-16T10:00:00Z'), 'Gone', 'Change it.');

        $answer = self::send(self::query(
            'mutation { fetchSyncSource(id: "' . self::ID . '") { source { name } newItems { title } announced '
            . 'problem { message whatToDo } userErrors { code } } }',
        ), [
            FetchSource::class => StandIn::giving(new Fetched(self::source(), [self::item()], true, $problem)),
            ShowSource::class => StandIn::giving(new ListedSource(self::source(), 1, null)),
        ]);

        self::assertSame(['data' => ['fetchSyncSource' => [
            'source' => ['name' => 'telex'],
            'newItems' => [['title' => 'Hírek']],
            'announced' => true,
            'problem' => ['message' => 'Gone', 'whatToDo' => 'Change it.'],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testExportsAreAConnectionOfOneSource(): void
    {
        $list = StandIn::giving(new ExportPage([new Export(
            self::ITEM,
            self::sourceNamed('imdb'),
            'ratings',
            new SavedFile('file-1', 'sync/imdb/exports/2026-12-16-090000-ratings.csv'),
            1452,
            new DateTimeImmutable('2026-12-16T09:00:00Z'),
        )], false, 1));

        $answer = self::send(
            self::query(
                '{ syncExports(source: "imdb") { nodes { id source export fileId path rows receivedAt } totalCount } }',
            ),
            [ListExports::class => $list],
        );

        self::assertEquals(new ExportsQuery(20, null, 'imdb'), $list->received());
        self::assertSame(['data' => ['syncExports' => ['nodes' => [[
            'id' => self::ITEM,
            'source' => 'imdb',
            'export' => 'ratings',
            'fileId' => 'file-1',
            'path' => 'sync/imdb/exports/2026-12-16-090000-ratings.csv',
            'rows' => 1452,
            'receivedAt' => '2026-12-16T09:00:00.000Z',
        ]], 'totalCount' => 1]]], Responses::json($answer));
    }

    public function testAnExportSourceIsAskedToFetchNotFetchedWhileTheRequestWaits(): void
    {
        $imdb = self::imdbSource();
        $ask = StandIn::giving($imdb->askedToFetch());

        $answer = self::send(self::query(
            'mutation { fetchSyncSource(id: "' . $imdb->id . '")'
            . ' { source { name kind connection } queued newExports { id } '
            . 'announced userErrors { code } } }',
        ), [
            ShowSource::class => StandIn::giving(new ListedSource($imdb, 0, null)),
            AskFetch::class => $ask,
            FetchSource::class => StandIn::giving(new BrokenPipe(new RuntimeException('not this one'), 'Fetch')),
        ]);

        self::assertEquals(new ById($imdb->id), $ask->received());
        self::assertSame(['data' => ['fetchSyncSource' => [
            'source' => ['name' => 'imdb', 'kind' => 'IMDB', 'connection' => 'imdb'],
            'queued' => true,
            'newExports' => [],
            'announced' => false,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testACodedSourceIsNoFeed(): void
    {
        $answer = self::send(
            self::query(
                'mutation { deleteSyncFeed(id: "' . self::ID . '") { source { name } userErrors { path code } } }',
            ),
            [DeleteFeed::class => StandIn::giving(new NotAFeed(self::sourceNamed('imdb')))],
        );

        self::assertSame(['data' => ['deleteSyncFeed' => [
            'source' => null,
            'userErrors' => [['path' => ['id'], 'code' => 'NOT_A_FEED']],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ syncSources { totalCount } }'),
            [ListSources::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindSourcePage'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type SyncSource', $json['data']['_service']['sdl']);
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    private static function source(): Source
    {
        $url = FeedUrl::from('https://telex.hu/rss');
        $interval = FetchInterval::from(1800);
        $keep = KeepCount::from(200);
        if (!$url instanceof FeedUrl || !$interval instanceof FetchInterval || !$keep instanceof KeepCount) {
            throw new LogicException('no source');
        }

        return new Source(
            self::ID,
            self::telex(),
            SourceKind::Feed,
            true,
            $interval,
            $keep,
            $url,
            ItemLink::Link,
            true,
            new DateTimeImmutable('2026-12-16T08:00:00Z'),
            new SourceStatus(
                new DateTimeImmutable('2026-12-16T10:00:00Z'),
                new DateTimeImmutable('2026-12-16T09:00:00Z'),
                new DateTimeImmutable('2026-12-16T10:00:00Z'),
                new Problem(
                    new DateTimeImmutable('2026-12-16T10:00:00Z'),
                    'The site answered HTTP 503',
                    'Nothing, if it passes: the next fetch tries again.',
                ),
            ),
        );
    }

    private static function item(): Item
    {
        return new Item(
            self::ITEM,
            self::telex(),
            'guid-1',
            'Hírek',
            'https://telex.hu/1',
            null,
            ['category' => ['Belföld', 'Sport']],
            new DateTimeImmutable('2026-12-16T09:00:00Z'),
        );
    }

    private static function imdbSource(): Source
    {
        $interval = FetchInterval::from(86400);
        $keep = KeepCount::from(30);
        if (!$interval instanceof FetchInterval || !$keep instanceof KeepCount) {
            throw new LogicException('no source');
        }

        return new Source(
            '01a28000-0000-7000-8000-000000000001',
            self::sourceNamed('imdb'),
            SourceKind::Imdb,
            false,
            $interval,
            $keep,
            null,
            ItemLink::Link,
            false,
            new DateTimeImmutable('2026-12-16T08:00:00Z'),
        );
    }

    private static function sourceNamed(string $name): SourceName
    {
        $sourceName = SourceName::from($name);

        return $sourceName instanceof SourceName ? $sourceName : throw new LogicException("no $name");
    }

    private static function telex(): SourceName
    {
        $name = SourceName::from('telex');

        return $name instanceof SourceName ? $name : throw new LogicException('no name');
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
