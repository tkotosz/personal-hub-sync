<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Source;
use App\Domain\YouTube;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\YouTube\Api;
use App\Infrastructure\YouTube\ApiFailure;
use App\Infrastructure\YouTube\Subscriptions;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\parse_url;

final class YouTubeTest extends TestCase
{
    private const string A = 'UCaaaaaaaaaaaaaaaaaaaaaa';
    private const string B = 'UCbbbbbbbbbbbbbbbbbbbbbb';

    private TestClock $clock;
    private Source $source;

    protected function setUp(): void
    {
        $this->clock = new TestClock();
        $sources = new InMemorySources(new InMemoryItems());
        $sources->addCoded($this->clock->now());
        $s = $sources->find(YouTube::SOURCE_ID);
        self::assertNotNull($s);
        $this->source = $s->withSettings(true, $s->interval, $s->keep, null, $s->itemLink)->remembering([
            'identity' => self::A, 'refreshed' => $this->clock->now()->getTimestamp() - 86400,
            'count' => 1, 'sub:' . self::B => 'Old', 'head:' . self::B => 'prior000001',
        ]);
    }

    private function adapter(MockHttpClient $http): Subscriptions
    {
        $auth = new MockHttpClient(new MockResponse('{"accessToken":"fixture"}'));
        return new Subscriptions($http, new Connections($auth, 'service', $this->clock), $this->clock);
    }

    private static function identity(): MockResponse
    {
        return new MockResponse(json_encode(['items' => [['id' => self::A, 'snippet' => ['title' => 'Viewer']]]]));
    }

    private static function page(string $id, ?string $next = null): MockResponse
    {
        return new MockResponse(json_encode(['items' => [['snippet' => [
            'resourceId' => ['channelId' => $id], 'title' => 'Channel',
        ]]], 'nextPageToken' => $next]));
    }

    public function testFullSubscriptionPaginationAndIndependentChecks(): void
    {
        $http = new MockHttpClient([
            self::identity(), self::page(self::A, 'two'), self::page(self::B),
            new MockResponse(''), new MockResponse('', ['http_code' => 500]),
            new MockResponse(''), new MockResponse(json_encode(['items' => [[
                'id' => self::A, 'contentDetails' => ['relatedPlaylists' => ['uploads' => 'list']],
            ]]])), new MockResponse('{"items":[]}'),
        ]);
        $batch = $this->adapter($http)->uploads($this->source);
        self::assertSame(2, $batch->state['count'] ?? null);
        self::assertSame(1, $batch->state['incomplete'] ?? null);
        self::assertArrayHasKey('checked:' . self::A, $batch->state ?? []);
        self::assertSame('prior000001', $batch->state['head:' . self::B] ?? null);
        self::assertNotNull($batch->partial);
        self::assertMatchesRegularExpression(
            '/^Incomplete YouTube uploads \(1 [a-z0-9-]+\)\.$/',
            $batch->partial->message,
        );
    }

    public function testFailedSecondPageOrEmptySnapshotCannotUnsubscribe(): void
    {
        foreach ([new MockResponse('{"items":[]}'), new MockResponse('private', ['http_code' => 500])] as $bad) {
            $http = new MockHttpClient([self::identity(), self::page(self::A, 'two'), $bad]);
            $batch = $this->adapter($http)->uploads($this->source);
            self::assertSame('Old', $batch->state['sub:' . self::B] ?? null);
            self::assertArrayNotHasKey('sub:' . self::A, $batch->state ?? []);
            self::assertSame($this->source->state['refreshed'], $batch->state['refreshed'] ?? null);
            self::assertNotNull($batch->partial);
            self::assertStringNotContainsString('private', $batch->partial->message);
        }
    }

    public function testBusyChannelChecksBothVideoPagesAndStopsAtKnownId(): void
    {
        $playlist = [];
        $videos = [];
        for ($i = 0; $i <= 50; ++$i) {
            $id = sprintf('example%04d', $i);
            $playlist[] = ['contentDetails' => ['videoId' => $id, 'videoPublishedAt' => '2026-12-16T07:00:00Z']];
            $videos[] = ['id' => $id, 'status' => ['privacyStatus' => 'public'], 'snippet' => [
                'channelId' => self::B, 'channelTitle' => 'Channel', 'title' => 'Upload',
                'publishedAt' => '2026-12-16T07:00:00Z', 'liveBroadcastContent' => 'none',
            ]];
        }
        $http = new MockHttpClient([
            new MockResponse(json_encode(['items' => [[
                'id' => self::B, 'contentDetails' => ['relatedPlaylists' => ['uploads' => 'list']],
            ]]])),
            new MockResponse(json_encode(['items' => array_slice($playlist, 0, 50), 'nextPageToken' => 'two'])),
            new MockResponse(json_encode(['items' => [$playlist[50]], 'nextPageToken' => 'unused'])),
            new MockResponse(json_encode(['items' => array_slice($videos, 0, 50)])),
            new MockResponse(json_encode(['items' => [$videos[50]]])),
        ]);
        $api = new Api($http, 'fixture', 0);
        $ids = $api->playlist(self::B, 'example0050', $this->clock->now()->modify('-7 days'));
        [$items] = $api->videos([...$ids, $ids[0]], self::B, false, $this->clock->now());
        self::assertCount(51, $items);
        self::assertSame(5, $api->requests());
        self::assertSame('no', $items[0]->fields['baseline'][0]);
    }

    public function testReconcilesRemovalAndQuietNewChannelOnlyAfterFullSnapshot(): void
    {
        $http = new MockHttpClient([
            self::identity(), self::page(self::A),
            new MockResponse(''), new MockResponse(json_encode(['items' => [[
                'id' => self::A, 'contentDetails' => ['relatedPlaylists' => ['uploads' => 'list']],
            ]]])), new MockResponse('{"items":[]}'),
        ]);
        $batch = $this->adapter($http)->uploads($this->source);
        self::assertNull($batch->partial);
        self::assertArrayNotHasKey('sub:' . self::B, $batch->state ?? []);
        self::assertArrayNotHasKey('head:' . self::B, $batch->state ?? []);
        self::assertArrayHasKey('checked:' . self::A, $batch->state ?? []);
        self::assertSame(0, $batch->state['incomplete'] ?? null);
    }

    public function testLostGrantForgetsAllStateWithoutCallingGoogle(): void
    {
        $http = new MockHttpClient([]);
        $auth = new MockHttpClient(new MockResponse('{"error":"not_granted"}', ['http_code' => 409]));
        $adapter = new Subscriptions($http, new Connections($auth, 'service', $this->clock), $this->clock);
        $batch = $adapter->uploads($this->source);
        self::assertSame([], $batch->state);
        self::assertTrue($batch->partial?->ownerMustAct);
        self::assertSame(0, $http->getRequestsCount());
    }

    public function testQuotaBackoffEvenOnManualRetry(): void
    {
        $http = new MockHttpClient([new MockResponse('', [
            'http_code' => 429, 'response_headers' => ['Retry-After: 7200'],
        ])]);
        $adapter = $this->adapter($http);
        $batch = $adapter->uploads($this->source);
        self::assertSame($this->clock->now()->getTimestamp() + 7200, $batch->state['backoff'] ?? null);
        $again = $adapter->uploads($this->source->remembering($batch->state ?? [])->askedToFetch());
        self::assertNotNull($again->partial);
        self::assertSame(1, $http->getRequestsCount());
    }

    public function testRefusedFeedsAreLeftAloneWhileThePlaylistsStandIn(): void
    {
        $now = $this->clock->now()->getTimestamp();
        $source = $this->source->remembering([
            'identity' => self::A, 'refreshed' => $now, 'interval' => 7200, 'count' => 2,
            'sub:' . self::A => 'One', 'head:' . self::A => 'prior000001', 'checked:' . self::A => $now - 7200,
            'audit:' . self::A => $now,
            'sub:' . self::B => 'Two', 'head:' . self::B => 'prior000001', 'checked:' . self::B => $now - 7200,
            'audit:' . self::B => $now,
        ]);
        $asked = [];
        $feeds = 0;
        $http = new MockHttpClient(function (string $method, string $url) use (&$asked, &$feeds): MockResponse {
            $path = basename((string) parse_url($url, PHP_URL_PATH));
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $asked[] = $path;
            $channel = is_string($query['id'] ?? null) ? $query['id'] : '';
            return match (true) {
                $path === 'videos.xml' => ++$feeds === 1
                    ? new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 7200']])
                    : new MockResponse(''),
                $path === 'channels' && isset($query['mine']) => self::identity(),
                $path === 'channels' => new MockResponse(json_encode(['items' => [[
                    'id' => $channel, 'contentDetails' => ['relatedPlaylists' => ['uploads' => "list-$channel"]],
                ]]])),
                $path === 'playlistItems' => new MockResponse(json_encode(['items' => [['contentDetails' => [
                    'videoId' => 'prior000001', 'videoPublishedAt' => '2026-12-01T07:00:00Z',
                ]]]])),
                default => new MockResponse(json_encode(['items' => [[
                    'id' => 'prior000001', 'status' => ['privacyStatus' => 'private'], 'snippet' => [
                        'channelId' => self::A, 'publishedAt' => '2026-12-01T07:00:00Z',
                    ],
                ]]])),
            };
        });
        $adapter = $this->adapter($http);

        $batch = $adapter->uploads($source);
        self::assertNull($batch->partial);
        self::assertSame(0, $batch->state['incomplete'] ?? null);
        self::assertSame($now + 7200, $batch->state['feedsAgain'] ?? null);
        self::assertArrayNotHasKey('backoff', $batch->state ?? []);
        $expected = ['videos.xml' => 1, 'channels' => 3, 'playlistItems' => 2, 'videos' => 2];
        self::assertSame($expected, self::counted($asked));

        $asked = [];
        $later = $source->remembering([...$batch->state ?? [], 'feedsAgain' => $now]);
        $later = $later->remembering([...$later->state, 'due:' . self::A => $now, 'due:' . self::B => $now]);
        $batch = $adapter->uploads($later);
        self::assertNull($batch->partial);
        self::assertArrayNotHasKey('feedsAgain', $batch->state ?? []);
        self::assertSame(2, self::counted($asked)['videos.xml'] ?? 0);
    }

    /**
     * @param list<string> $asked
     * @return array<string, int>
     */
    private static function counted(array $asked): array
    {
        $counts = ['videos.xml' => 0, 'channels' => 0, 'playlistItems' => 0, 'videos' => 0];
        foreach ($asked as $path) {
            $counts[$path] = ($counts[$path] ?? 0) + 1;
        }
        return $counts;
    }

    public function testOnlyPublishedVideosIncludingCompletedReplays(): void
    {
        $rows = [];
        foreach (['upcoming', 'live', 'none', 'completed'] as $i => $kind) {
            $rows[] = ['id' => "example000$i", 'status' => ['privacyStatus' => 'public'], 'snippet' => [
                'channelId' => self::B, 'channelTitle' => 'Channel', 'title' => 'Upload',
                'publishedAt' => '2026-12-16T07:00:00Z', 'liveBroadcastContent' => $kind,
            ]];
        }
        $http = new MockHttpClient(new MockResponse(json_encode(['items' => $rows])));
        $api = new Api($http, 'fixture', 0);
        [$videos, $pending] = $api->videos(array_column($rows, 'id'), self::B, true, $this->clock->now());
        self::assertSame(['example0000', 'example0001'], $pending);
        self::assertSame(['example0002', 'example0003'], array_column($videos, 'sourceItemId'));
        self::assertSame('yes', $videos[0]->fields['baseline'][0]);
        self::assertSame('https://www.youtube.com/watch?v=example0002', $videos[0]->url);
        $other = new Api(new MockHttpClient(new MockResponse(json_encode(['items' => $rows]))), 'fixture', 0);
        [$others, $otherPending] = $other->videos(array_column($rows, 'id'), self::A, false, $this->clock->now());
        self::assertSame([], $others);
        self::assertSame([], $otherPending);
    }

    public function testSkipsAnotherChannelsVideoInTheUploads(): void
    {
        $rows = [];
        foreach ([self::B, self::A] as $i => $owner) {
            $rows[] = ['id' => "example000$i", 'status' => ['privacyStatus' => 'public'], 'snippet' => [
                'channelId' => $owner, 'channelTitle' => 'Channel', 'title' => 'Upload',
                'publishedAt' => '2026-12-16T07:00:00Z', 'liveBroadcastContent' => 'none',
            ]];
        }
        $api = new Api(new MockHttpClient(new MockResponse(json_encode(['items' => $rows]))), 'fixture', 0);
        [$videos] = $api->videos(array_column($rows, 'id'), self::B, false, $this->clock->now());
        self::assertSame(['example0000'], array_column($videos, 'sourceItemId'));
    }

    public function testVideoNotAskedForStillFails(): void
    {
        $row = ['id' => 'example0009', 'status' => ['privacyStatus' => 'public'], 'snippet' => [
            'channelId' => self::B, 'channelTitle' => 'Channel', 'title' => 'Upload',
            'publishedAt' => '2026-12-16T07:00:00Z', 'liveBroadcastContent' => 'none',
        ]];
        $api = new Api(new MockHttpClient(new MockResponse(json_encode(['items' => [$row]]))), 'fixture', 0);
        try {
            $api->videos(['example0000'], self::B, false, $this->clock->now());
            self::fail('An answer for a video not asked for must fail the channel.');
        } catch (ApiFailure $failure) {
            self::assertSame('videos', $failure->reason);
        }
    }

    public function testChannelWithoutPublicVideosIsCheckedNotFailed(): void
    {
        $source = $this->source->remembering([
            'identity' => self::A, 'refreshed' => $this->clock->now()->getTimestamp(),
            'interval' => 7200, 'count' => 1, 'sub:' . self::B => 'Topic',
        ]);
        $http = new MockHttpClient([
            self::identity(),
            new MockResponse(''),
            self::uploads(),
            new MockResponse(
                json_encode(['error' => ['code' => 404, 'errors' => [['reason' => 'playlistNotFound']]]]),
                ['http_code' => 404],
            ),
        ]);
        $batch = $this->adapter($http)->uploads($source);
        self::assertNull($batch->partial);
        self::assertSame(0, $batch->state['incomplete'] ?? null);
        self::assertArrayHasKey('checked:' . self::B, $batch->state ?? []);
        self::assertArrayNotHasKey('failed:' . self::B, $batch->state ?? []);
        self::assertSame('', $batch->state['head:' . self::B] ?? null);
    }

    public function testOtherNotFoundStillFailsWithItsStatus(): void
    {
        $http = new MockHttpClient([
            self::uploads(),
            new MockResponse('{"error":{"errors":[{"reason":"notFound"}]}}', ['http_code' => 404]),
        ]);
        try {
            (new Api($http, 'fixture', 0))->playlist(self::B, '', $this->clock->now());
            self::fail('A 404 other than playlistNotFound must fail the channel.');
        } catch (ApiFailure $failure) {
            self::assertSame('http-404', $failure->reason);
        }
    }

    public function testGapSearchStopsAtSinceWhenTheHeadIsGone(): void
    {
        $page = [];
        for ($i = 0; $i < 50; ++$i) {
            $page[] = ['contentDetails' => [
                'videoId' => sprintf('example%04d', $i),
                'videoPublishedAt' => $i < 40 ? '2026-12-15T07:00:00Z' : '2026-12-01T07:00:00Z',
            ]];
        }
        $http = new MockHttpClient([
            self::uploads(),
            new MockResponse(json_encode(['items' => $page, 'nextPageToken' => 'more'])),
        ]);
        $api = new Api($http, 'fixture', 0);
        $ids = $api->playlist(self::B, 'goneheadxxx', $this->clock->now()->modify('-7 days'));
        self::assertCount(50, $ids);
        self::assertSame(2, $api->requests());
    }

    public function testScheduledStreamNeverBecomesTheHead(): void
    {
        $source = $this->source->remembering([
            'identity' => self::A, 'refreshed' => $this->clock->now()->getTimestamp(),
            'interval' => 7200, 'count' => 1, 'sub:' . self::B => 'Channel',
        ]);
        $rows = [];
        foreach (['example0000' => 'upcoming', 'example0001' => 'none'] as $id => $kind) {
            $rows[] = ['id' => $id, 'status' => ['privacyStatus' => 'public'], 'snippet' => [
                'channelId' => self::B, 'channelTitle' => 'Channel', 'title' => 'Upload',
                'publishedAt' => '2026-12-15T07:00:00Z', 'liveBroadcastContent' => $kind,
            ]];
        }
        $http = new MockHttpClient([
            self::identity(),
            new MockResponse(''),
            self::uploads(),
            new MockResponse(json_encode(['items' => array_map(
                static fn (array $row): array => ['contentDetails' => [
                    'videoId' => $row['id'], 'videoPublishedAt' => '2026-12-15T07:00:00Z',
                ]],
                $rows,
            )])),
            new MockResponse(json_encode(['items' => $rows])),
        ]);
        $batch = $this->adapter($http)->uploads($source);
        self::assertNull($batch->partial);
        self::assertSame('example0001', $batch->state['head:' . self::B] ?? null);
        self::assertSame('example0000', $batch->state['pending:' . self::B] ?? null);
    }

    private static function uploads(): MockResponse
    {
        return new MockResponse(json_encode(['items' => [[
            'id' => self::B, 'contentDetails' => ['relatedPlaylists' => ['uploads' => 'list']],
        ]]]));
    }
}
