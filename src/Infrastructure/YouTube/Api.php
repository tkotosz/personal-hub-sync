<?php

declare(strict_types=1);

namespace App\Infrastructure\YouTube;

use App\Domain\IncomingItem;
use App\Domain\ItemLink;
use App\Infrastructure\Feeds\FeedParser;
use App\Infrastructure\Feeds\HttpFeedReader;
use DateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match;

/** One authorized identity per batch. Only the API host ever receives authorization. */
final class Api
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $token,
        private int $requests,
    ) {
    }

    public function requests(): int
    {
        return $this->requests;
    }

    /** @return array{string, string} */
    public function identity(): array
    {
        $items = $this->get('channels', ['mine' => 'true', 'part' => 'snippet'])['items'];
        if (count($items) !== 1) {
            throw new ApiFailure('identity', reconnect: true);
        }
        return [self::channel(self::field($items[0], 'id')), self::text(self::field($items[0], 'snippet', 'title'))];
    }

    /** @return array<string, string> channel id => name, only after the final page */
    public function channels(): array
    {
        $channels = [];
        $expected = null;
        $query = ['mine' => 'true', 'part' => 'snippet', 'maxResults' => '50'];
        $seen = [];
        do {
            $page = $this->get('subscriptions', $query);
            $expected ??= $page['pageInfo']['totalResults'] ?? null;
            if ($page['items'] === [] || ($page['pageInfo']['totalResults'] ?? $expected) !== $expected) {
                throw new ApiFailure('subscriptions');
            }
            foreach ($page['items'] as $row) {
                $id = self::channel(self::field($row, 'snippet', 'resourceId', 'channelId'));
                $channels[$id] = self::text(self::field($row, 'snippet', 'title'));
            }
            $next = $page['nextPageToken'] ?? null;
            if ($next === null) {
                if ($expected !== null && count($channels) !== $expected) {
                    throw new ApiFailure('subscriptions');
                }
                return $channels;
            }
            $key = self::text($next);
            if (isset($seen[$key])) {
                throw new ApiFailure('subscriptions');
            }
            $seen[$key] = true;
            $query['pageToken'] = $key;
        } while (count($seen) < 100);
        throw new ApiFailure('page-limit');
    }

    /**
     * The channel's latest uploads by its public feed, which costs no API call. Empty when it gives nothing usable.
     *
     * @return list<non-empty-string>
     * @throws FeedLimited
     */
    public function feed(string $channel): array
    {
        try {
            $response = $this->http->request('GET', 'https://www.youtube.com/feeds/videos.xml', [
                'query' => ['channel_id' => self::channel($channel)], 'max_redirects' => 0, 'max_duration' => 5,
            ]);
            $status = $response->getStatusCode();
            if ($status === 429 || $status === 503) {
                $wait = (int) ($response->getHeaders(false)['retry-after'][0] ?? 0);
                throw new FeedLimited(max(3600, $wait));
            }
            if ($status !== 200) {
                return [];
            }
            $xml = '';
            foreach ($this->http->stream($response) as $chunk) {
                $xml .= $chunk->getContent();
                if (strlen($xml) > HttpFeedReader::MAX_BYTES) {
                    $response->cancel();
                    return [];
                }
            }
        } catch (ExceptionInterface) {
            return [];
        }
        $feed = (new FeedParser())->parse($xml, ItemLink::Link);
        $ids = [];
        foreach ($feed->items ?? [] as $entry) {
            if (
                preg_match('/^yt:video:([a-zA-Z0-9_-]{11})$/D', $entry->sourceItemId, $match) !== 1
                || !isset($match[1]) || $entry->publishedAt === null
                || !in_array($entry->url, [self::url($match[1]), "https://www.youtube.com/shorts/$match[1]"], true)
            ) {
                return [];
            }
            // videos.list verifies ownership and supplies the canonical timestamp and title.
            $ids[] = $match[1];
        }
        return $ids;
    }

    /**
     * The channel's uploads, newest first, back to $head or to the first page reaching past $since,
     * whichever comes first: a head that is gone (deleted, or a stream that left its place) must
     * not walk the whole history of a busy channel.
     *
     * @return list<non-empty-string>
     */
    public function playlist(string $channel, string $head, DateTimeImmutable $since): array
    {
        $row = $this->get('channels', ['part' => 'contentDetails', 'id' => $channel])['items'][0] ?? [];
        if (self::field($row, 'id') !== $channel) {
            throw new ApiFailure('channel');
        }
        $query = [
            'part' => 'contentDetails',
            'playlistId' => self::text(self::field($row, 'contentDetails', 'relatedPlaylists', 'uploads')),
            'maxResults' => '50',
        ];
        $ids = [];
        $seen = [];
        do {
            try {
                $page = $this->get('playlistItems', $query);
            } catch (PlaylistNotFound) {
                if ($ids !== []) {
                    throw new ApiFailure('playlist');
                }
                // A channel without public videos: nothing uploaded, nothing missed.
                return [];
            }
            if ($page['items'] === [] && ($ids !== [] || $head !== '')) {
                throw new ApiFailure('playlist');
            }
            $old = false;
            foreach ($page['items'] as $item) {
                $id = self::video(self::field($item, 'contentDetails', 'videoId'));
                $ids[] = $id;
                $date = self::published(self::field($item, 'contentDetails', 'videoPublishedAt'));
                $old = $date < $since;
                if ($id === $head) {
                    return $ids;
                }
            }
            $next = $page['nextPageToken'] ?? null;
            if ($next === null || $old) {
                return $ids;
            }
            $key = self::text($next);
            if (isset($seen[$key]) || $page['items'] === []) {
                throw new ApiFailure('playlist');
            }
            $seen[$key] = true;
            $query['pageToken'] = $key;
        } while (count($seen) < 50);
        throw new ApiFailure('page-limit');
    }

    /**
     * Only the channel's own videos: an uploads list may hold another channel's (an artist's VEVO
     * videos, a collaboration), which are skipped.
     *
     * @param list<string> $ids
     * @return array{list<IncomingItem>, list<string>} available and still pending
     */
    public function videos(array $ids, string $channel, bool $baseline, DateTimeImmutable $now): array
    {
        $items = $pending = [];
        foreach (array_chunk(array_unique($ids), 50) as $chunk) {
            $page = $this->get('videos', ['part' => 'snippet,status', 'id' => implode(',', $chunk)]);
            $missing = array_fill_keys($chunk, true);
            foreach ($page['items'] as $row) {
                $id = self::video(self::field($row, 'id'));
                $snippet = self::field($row, 'snippet');
                if (!isset($missing[$id])) {
                    throw new ApiFailure('videos');
                }
                unset($missing[$id]);
                if (self::field($snippet, 'channelId') !== $channel) {
                    continue;
                }
                $published = self::published(self::field($snippet, 'publishedAt'));
                if (self::text(self::field($row, 'status', 'privacyStatus')) !== 'public') {
                    continue;
                }
                $broadcast = self::text(self::field($snippet, 'liveBroadcastContent'));
                if (!in_array($broadcast, ['none', 'completed'], true) || $published > $now) {
                    $pending[] = $id;
                    continue;
                }
                if ($published < $now->modify('-28 days')) {
                    continue;
                }
                $title = self::text(self::field($snippet, 'title'));
                $items[] = new IncomingItem($id, $title, self::url($id), $published, [
                    'channelId' => [$channel],
                    'channel' => [self::text(self::field($snippet, 'channelTitle'))],
                    'baseline' => [$baseline ? 'yes' : 'no'],
                ]);
            }
            if ($missing !== []) {
                throw new ApiFailure('videos');
            }
        }
        return [$items, $pending];
    }

    /** @param array<string, string> $query
     * @return array{items:list<array<string,mixed>>,nextPageToken?:mixed,pageInfo?:array{totalResults?:int}}
     */
    private function get(string $resource, array $query): array
    {
        // All four resources are list operations. Keep headroom for other clients and failed calls.
        if ($this->requests >= 8800) {
            throw new ApiFailure('daily-budget', 3600);
        }
        ++$this->requests;
        try {
            $response = $this->http->request('GET', "https://www.googleapis.com/youtube/v3/$resource", [
                'auth_bearer' => $this->token, 'query' => $query, 'max_redirects' => 0, 'max_duration' => 10,
            ]);
            $status = $response->getStatusCode();
            if ($status === 401) {
                throw new ApiFailure('unauthorized', reconnect: true);
            }
            if ($status === 429 || $status === 403 || $status === 503) {
                $wait = (int) ($response->getHeaders(false)['retry-after'][0] ?? 0);
                if ($status === 403) {
                    $body = $response->getContent(false);
                    if (str_contains($body, 'insufficientPermissions')) {
                        throw new ApiFailure('permissions', reconnect: true);
                    }
                    if (str_contains($body, 'playlistItemsNotAccessible')) {
                        throw new ApiFailure('playlist-not-accessible');
                    }
                }
                throw new ApiFailure('rate-limited', max(3600, $wait));
            }
            $missingPlaylist = $status === 404 && $resource === 'playlistItems'
                && str_contains($response->getContent(false), 'playlistNotFound');
            if ($missingPlaylist) {
                throw new PlaylistNotFound();
            }
            if ($status !== 200) {
                throw new ApiFailure("http-$status");
            }
            $data = $response->toArray();
        } catch (ExceptionInterface) {
            throw new ApiFailure('transport');
        }
        if (!is_array($data['items'] ?? null) || !array_is_list($data['items'])) {
            throw new ApiFailure('malformed');
        }
        foreach ($data['items'] as $row) {
            if (!is_array($row)) {
                throw new ApiFailure('malformed');
            }
        }
        /** @var array{items:list<array<string,mixed>>,nextPageToken?:mixed,pageInfo?:array{totalResults?:int}} $data */
        return $data;
    }

    private static function field(mixed $row, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            $row = is_array($row) ? ($row[$key] ?? null) : null;
        }
        return $row;
    }

    /** @return non-empty-string */
    private static function text(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new ApiFailure('malformed');
        }
        return $value;
    }

    private static function channel(mixed $value): string
    {
        $id = self::text($value);
        return preg_match('/^UC[a-zA-Z0-9_-]{22}$/D', $id) === 1 ? $id : throw new ApiFailure('malformed');
    }

    /** @return non-empty-string */
    private static function video(mixed $value): string
    {
        $id = self::text($value);
        return preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id) === 1 ? $id : throw new ApiFailure('malformed');
    }

    private static function published(mixed $value): DateTimeImmutable
    {
        $time = self::text($value);
        if (preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?Z$/D', $time) !== 1) {
            throw new ApiFailure('malformed');
        }
        return FeedParser::time($time) ?? throw new ApiFailure('malformed');
    }

    private static function url(string $id): string
    {
        return "https://www.youtube.com/watch?v=$id";
    }
}
