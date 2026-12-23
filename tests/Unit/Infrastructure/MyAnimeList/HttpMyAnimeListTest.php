<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\MyAnimeList;

use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeSeason;
use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\Manga;
use App\Domain\MyAnimeListList;
use App\Infrastructure\MyAnimeList\HttpMyAnimeList;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/**
 * Unit tests of the MyAnimeList client on a stand-in HTTP client playing connections and
 * MyAnimeList's API v2 (made-up entries in the shape of its spec): what each answer becomes.
 */
final class HttpMyAnimeListTest extends TestCase
{
    /** @var list<array{string, array<mixed>}> the requests: URL, options */
    private array $requests = [];

    public function testEntriesBecomeVersionedItemsWithTheirFields(): void
    {
        $read = $this->client([self::page([self::anime(52991, 'Quiet Harbor', '2026-12-16T09:00:00+00:00')])])
            ->changed(MyAnimeListList::Anime, null);

        self::assertInstanceOf(IncomingItems::class, $read);
        self::assertCount(1, $read->items);
        $item = $read->items[0];
        self::assertSame('anime:52991@2026-12-16T09:00:00+00:00', $item->sourceItemId);
        self::assertSame('Quiet Harbor', $item->title);
        self::assertSame('https://myanimelist.net/anime/52991', $item->url);
        self::assertSame([
            'kind' => ['anime'],
            'malId' => ['52991'],
            'title' => ['Quiet Harbor'],
            'englishTitle' => ['Quiet Harbor (EN)'],
            'mediaType' => ['tv'],
            'status' => ['watching'],
            'score' => ['8'],
            'progress' => ['10'],
            'total' => ['12'],
            'startDate' => ['2026-12-01'],
            'timesAgain' => ['0'],
            'updatedAt' => ['2026-12-16T09:00:00+00:00'],
        ], $item->fields);
        $url = $this->requests[1][0] ?? '';
        self::assertStringStartsWith('https://api.myanimelist.net/v2/users/owner/animelist?', $url);
        self::assertStringContainsString('sort=list_updated_at', $url);
        $headers = json_encode($this->requests[1][1]['headers'] ?? []);
        self::assertStringContainsString(json_encode('X-MAL-CLIENT-ID: made-up-client'), $headers);
    }

    public function testTheReadStopsAtAnEntryChangedBeforeSince(): void
    {
        $read = $this->client([self::page([
            self::anime(1, 'New', '2026-12-16T09:00:00+00:00'),
            self::anime(2, 'Same time', '2026-12-10T10:00:00+00:00'),
            self::anime(3, 'Older', '2026-12-01T00:00:00+00:00'),
        ], 'https://api.myanimelist.net/v2/users/owner/animelist?offset=1000')])
            ->changed(MyAnimeListList::Anime, '2026-12-10T10:00:00+00:00');

        self::assertInstanceOf(IncomingItems::class, $read);
        self::assertSame(['New', 'Same time'], array_map(static fn ($i) => $i->title, $read->items));
        self::assertCount(2, $this->requests, 'connections, then one page: the next page is not read');
    }

    public function testPagesAreFollowed(): void
    {
        $read = $this->client([
            self::page(
                [self::anime(1, 'First page', '2026-12-16T09:00:00+00:00')],
                'https://api.myanimelist.net/v2/users/owner/animelist?offset=1000',
            ),
            self::page([self::anime(2, 'Second page', '2026-12-15T09:00:00+00:00')]),
        ])->changed(MyAnimeListList::Anime, null);

        self::assertInstanceOf(IncomingItems::class, $read);
        self::assertSame(['First page', 'Second page'], array_map(static fn ($i) => $i->title, $read->items));
    }

    public function testAMangaEntryTakesChapters(): void
    {
        $read = $this->client([self::page([[
            'node' => ['id' => 2, 'title' => 'Iron Garden', 'media_type' => 'manga', 'num_chapters' => 0],
            'list_status' => [
                'status' => 'reading',
                'score' => 0,
                'num_chapters_read' => 40,
                'num_times_reread' => 1,
                'updated_at' => '2026-12-09T08:00:00+00:00',
            ],
        ]])])->changed(MyAnimeListList::Manga, null);

        self::assertInstanceOf(IncomingItems::class, $read);
        self::assertSame(['40'], $read->items[0]->fields['progress'] ?? null);
        self::assertSame(['1'], $read->items[0]->fields['timesAgain'] ?? null);
        self::assertSame(['0'], $read->items[0]->fields['score'] ?? null);
    }

    public function testTheAnimeOfAPlaceOfTheListAreReadInFull(): void
    {
        $read = $this->client([
            self::page([[
                'node' => [
                    'id' => 7,
                    'title' => 'Hoshi no Minato',
                    'alternative_titles' => ['synonyms' => ['Hoshiminato'], 'en' => 'Harbor Stars', 'ja' => '星の港'],
                    'media_type' => 'tv',
                    'start_date' => '2026-10-04',
                    'end_date' => '2026-12-20',
                    'status' => 'finished_airing',
                ],
                'list_status' => ['status' => 'watching', 'num_episodes_watched' => 9],
            ]], 'https://api.myanimelist.net/v2/users/owner/animelist?offset=1000'),
            self::page([
                ['node' => ['id' => 8, 'title' => 'Kumo no Fune', 'alternative_titles' => ['en' => '']]],
                ['node' => ['title' => 'Without an id']],
            ]),
        ])->listed(AnimeListStatus::Watching);

        self::assertEquals([
            new Anime(
                7,
                'Hoshi no Minato',
                'Harbor Stars',
                ['Hoshi no Minato', 'Harbor Stars', 'Hoshiminato'],
                'tv',
                '2026-10-04',
                '2026-12-20',
                true,
                AnimeListStatus::Watching,
                9,
            ),
            new Anime(
                8,
                'Kumo no Fune',
                null,
                ['Kumo no Fune'],
                'unknown',
                null,
                null,
                false,
                AnimeListStatus::Watching,
            ),
        ], $read);
        self::assertStringContainsString('/users/owner/animelist?status=watching&', $this->requests[1][0] ?? '');
    }

    public function testTheMangaBeingReadAreReadInFull(): void
    {
        $read = $this->client([self::page([
            [
                'node' => ['id' => 7, 'title' => 'Tetsu no Niwa', 'media_type' => 'manhwa', 'start_date' => '2022-03',
                    'alternative_titles' => ['en' => 'Iron Garden', 'synonyms' => ['The Garden']]],
                'list_status' => ['status' => 'reading', 'num_chapters_read' => 40],
            ],
            ['node' => ['id' => 8, 'title' => 'Kumo no Fune', 'media_type' => 'light_novel']],
            ['node' => ['title' => 'No number']],
        ])])->reading();

        self::assertEquals([
            new Manga(
                7,
                'Tetsu no Niwa',
                'Iron Garden',
                ['Tetsu no Niwa', 'Iron Garden', 'The Garden'],
                'manhwa',
                2022,
                40,
            ),
            new Manga(8, 'Kumo no Fune', null, ['Kumo no Fune'], 'light_novel', null, 0),
        ], $read);
        $url = $this->requests[1][0] ?? '';
        self::assertStringStartsWith('https://api.myanimelist.net/v2/users/owner/mangalist?status=reading&', $url);
    }

    public function testASeasonIsReadWithoutThePlaceOnTheList(): void
    {
        $read = $this->client([self::page([['node' => ['id' => 9, 'title' => 'Yuki Machi', 'media_type' => 'ona']]])])
            ->season(AnimeSeason::at(new DateTimeImmutable('2027-01-08')));

        self::assertEquals(
            [new Anime(9, 'Yuki Machi', null, ['Yuki Machi'], 'ona', null, null, false)],
            $read,
        );
        self::assertStringStartsWith(
            'https://api.myanimelist.net/v2/anime/season/2027/winter?',
            $this->requests[1][0] ?? '',
        );
    }

    public function testASeasonThatIsNotAnsweredIsAProblem(): void
    {
        $read = $this->client([new MockResponse('', ['http_code' => 503])])
            ->season(AnimeSeason::at(new DateTimeImmutable('2027-01-08')));

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertSame('MyAnimeList answered HTTP 503 for the winter 2027 season', $read->message);
        self::assertFalse($read->ownerMustAct);
    }

    public function testAPrivateListIsAProblemForTheOwner(): void
    {
        $read = $this->client([new MockResponse('{"error": "forbidden"}', ['http_code' => 403])])
            ->changed(MyAnimeListList::Anime, null);

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertTrue($read->ownerMustAct);
    }

    public function testNoConnectionIsAProblemForTheOwner(): void
    {
        $read = $this->client([], new MockResponse('{"error": "not_granted"}', ['http_code' => 409]))
            ->changed(MyAnimeListList::Anime, null);

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertTrue($read->ownerMustAct);
        self::assertSame('No MyAnimeList connection for sync (not_granted)', $read->message);
    }

    public function testAServerErrorIsAProblemThatPasses(): void
    {
        $read = $this->client([new MockResponse('', ['http_code' => 503])])->changed(MyAnimeListList::Anime, null);

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertFalse($read->ownerMustAct);
    }

    /** @param list<MockResponse> $pages MyAnimeList's answers, in turn */
    private function client(array $pages, ?MockResponse $connections = null): HttpMyAnimeList
    {
        $this->requests = [];
        $answer = function (string $method, string $url, array $options) use (&$pages, $connections): MockResponse {
            $this->requests[] = [$url, $options];
            if (str_contains($url, '/connections/myanimelist/credential')) {
                return $connections ?? new MockResponse(json_encode([
                    'kind' => 'fields',
                    'fields' => ['client_id' => 'made-up-client', 'username' => 'owner'],
                ]));
            }

            return array_shift($pages) ?? new MockResponse('{"data": []}');
        };
        $http = new MockHttpClient($answer);

        return new HttpMyAnimeList(
            $http,
            new Connections($http, 'service-token', new TestClock(), 'http://connections:8080'),
        );
    }

    /** @param list<array<string, mixed>> $entries */
    private static function page(array $entries, ?string $next = null): MockResponse
    {
        return new MockResponse(json_encode(['data' => $entries, 'paging' => $next === null ? [] : ['next' => $next]]));
    }

    /** @return array<string, mixed> */
    private static function anime(int $id, string $title, string $updatedAt): array
    {
        return [
            'node' => [
                'id' => $id,
                'title' => $title,
                'alternative_titles' => ['en' => "$title (EN)"],
                'media_type' => 'tv',
                'num_episodes' => 12,
            ],
            'list_status' => [
                'status' => 'watching',
                'score' => 8,
                'num_episodes_watched' => 10,
                'start_date' => '2026-12-01',
                'num_times_rewatched' => 0,
                'updated_at' => $updatedAt,
            ],
        ];
    }
}
