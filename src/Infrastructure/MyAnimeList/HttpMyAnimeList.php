<?php

declare(strict_types=1);

namespace App\Infrastructure\MyAnimeList;

use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeSeason;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Manga;
use App\Domain\MyAnimeList;
use App\Domain\MyAnimeListList;
use DateTimeZone;
use Exception;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Safe\DateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The owner's public MyAnimeList lists through MyAnimeList's API v2 (`/users/<name>/animelist`,
 * `/mangalist`), with the app's client id in `X-MAL-CLIENT-ID` (the connection `myanimelist`
 * granted to sync: `client_id`, `username`; kept in memory only). Sorted by the list's last change,
 * newest first, a page of 1000 at a time, read until an entry changed before `since`. Also the anime of
 * one place of the list, the manga being read, and those of a season (`/anime/season/<year>/<season>`), with their
 * dates. Give it an HTTP client without a logger: the client id is in the headers.
 */
final readonly class HttpMyAnimeList implements MyAnimeList
{
    private const string API = 'https://api.myanimelist.net/v2';
    private const string PROVIDER = 'myanimelist';
    private const int PAGES = 20;
    private const string TITLE = 'alternative_titles,media_type,start_date,end_date,status';

    public function __construct(private HttpClientInterface $http, private Connections $connections)
    {
    }

    public function changed(MyAnimeListList $list, ?string $since): IncomingItems|FetchProblem
    {
        $account = $this->account();
        if ($account instanceof FetchProblem) {
            return $account;
        }
        [$clientId, $username] = $account;
        $url = self::API . '/users/' . rawurlencode($username) . "/{$list->value}list?" . http_build_query([
            'fields' => 'list_status,alternative_titles,media_type,num_episodes,num_chapters',
            'sort' => 'list_updated_at',
            'limit' => 1000,
            'nsfw' => 'true',
        ]);
        $items = [];
        for ($page = 0; $page < self::PAGES && $url !== null; ++$page) {
            $answer = $this->get($url, $clientId, "$list->value list");
            if ($answer instanceof FetchProblem) {
                return $answer;
            }
            $data = is_array($answer['data'] ?? null) ? $answer['data'] : [];
            foreach ($data as $entry) {
                $item = is_array($entry) ? self::item($list, $entry) : null;
                if ($item === null) {
                    continue;
                }
                $updatedAt = $item->fields['updatedAt'][0] ?? '';
                if ($since !== null && $updatedAt < $since) {
                    return new IncomingItems($items);
                }
                $items[] = $item;
            }
            $url = self::nextPage($answer);
        }

        return new IncomingItems($items);
    }

    public function listed(AnimeListStatus $status): array|FetchProblem
    {
        $account = $this->account();

        return $account instanceof FetchProblem ? $account : $this->anime(
            '/users/' . rawurlencode($account[1]) . '/animelist?' . http_build_query([
                'status' => $status->value,
                'fields' => 'list_status,' . self::TITLE,
                'limit' => 1000,
                'nsfw' => 'true',
            ]),
            $account[0],
            'anime list',
            $status,
        );
    }

    public function reading(): array|FetchProblem
    {
        $account = $this->account();
        if ($account instanceof FetchProblem) {
            return $account;
        }
        $entries = $this->entries(
            '/users/' . rawurlencode($account[1]) . '/mangalist?' . http_build_query([
                'status' => 'reading',
                'fields' => 'list_status,alternative_titles,media_type,start_date',
                'limit' => 1000,
                'nsfw' => 'true',
            ]),
            $account[0],
            'manga list',
        );

        return $entries instanceof FetchProblem
            ? $entries
            : array_values(array_filter(array_map(self::manga(...), $entries)));
    }

    public function season(AnimeSeason $season): array|FetchProblem
    {
        $account = $this->account();

        return $account instanceof FetchProblem ? $account : $this->anime(
            "/anime/season/{$season->year}/{$season->name()}?" . http_build_query([
                'fields' => self::TITLE,
                'limit' => 500,
            ]),
            $account[0],
            "{$season->name()} {$season->year} season",
        );
    }

    /** @return array{string, string}|FetchProblem the client id and the username */
    private function account(): array|FetchProblem
    {
        try {
            $fields = $this->connections->credential(self::PROVIDER)->fields;
        } catch (NoCredential $missing) {
            return new FetchProblem(
                "No MyAnimeList connection for sync ($missing->reason)",
                'Fill the MyAnimeList connection (your MyAnimeList app\'s client id and your username) on the'
                . ' Connections screen and grant it to sync.',
                true,
            );
        } catch (ConnectionsUnavailable) {
            return new FetchProblem('connections did not answer', 'Nothing, if it passes: the next fetch tries again.');
        }
        $clientId = trim($fields['client_id'] ?? '');
        $username = trim($fields['username'] ?? '');

        return $clientId === '' || $username === ''
            ? self::refused('the connection lacks the client id or the username')
            : [$clientId, $username];
    }

    /** @return list<Anime>|FetchProblem every page of the anime at this path */
    private function anime(
        string $path,
        string $clientId,
        string $what,
        ?AnimeListStatus $status = null,
    ): array|FetchProblem {
        $entries = $this->entries($path, $clientId, $what);

        return $entries instanceof FetchProblem ? $entries : array_values(array_filter(array_map(
            static fn (array $entry): ?Anime => self::title($entry, $status),
            $entries,
        )));
    }

    /** @return list<array<array-key, mixed>>|FetchProblem every page of the titles at this path */
    private function entries(string $path, string $clientId, string $what): array|FetchProblem
    {
        $entries = [];
        $url = self::API . $path;
        for ($page = 0; $page < self::PAGES && $url !== null; ++$page) {
            $answer = $this->get($url, $clientId, $what);
            if ($answer instanceof FetchProblem) {
                return $answer;
            }
            foreach (is_array($answer['data'] ?? null) ? $answer['data'] : [] as $entry) {
                if (is_array($entry)) {
                    $entries[] = $entry;
                }
            }
            $url = self::nextPage($answer);
        }

        return $entries;
    }

    /** @param array<array-key, mixed> $entry */
    private static function manga(array $entry): ?Manga
    {
        // a manga has the same titles and dates as an anime; what an anime counts, it does not have
        $title = self::title($entry, null);
        $list = is_array($entry['list_status'] ?? null) ? $entry['list_status'] : [];
        $read = $list['num_chapters_read'] ?? null;

        return $title === null ? null : new Manga(
            $title->id,
            $title->title,
            $title->englishTitle,
            $title->names,
            $title->format,
            $title->startsOn === null ? null : (int) substr($title->startsOn, 0, 4),
            is_int($read) ? $read : 0,
        );
    }

    /** @param array<array-key, mixed> $entry */
    private static function title(array $entry, ?AnimeListStatus $status): ?Anime
    {
        $node = is_array($entry['node'] ?? null) ? $entry['node'] : [];
        $text = static fn (string $name): ?string
            => is_string($node[$name] ?? null) && $node[$name] !== '' ? $node[$name] : null;
        $id = $node['id'] ?? null;
        $title = $text('title');
        if (!is_int($id) || $title === null) {
            return null;
        }
        $titles = is_array($node['alternative_titles'] ?? null) ? $node['alternative_titles'] : [];
        $english = is_string($titles['en'] ?? null) && $titles['en'] !== '' ? $titles['en'] : null;
        $others = is_array($titles['synonyms'] ?? null) ? $titles['synonyms'] : [];
        $list = is_array($entry['list_status'] ?? null) ? $entry['list_status'] : [];
        $watched = $list['num_episodes_watched'] ?? null;

        return new Anime(
            $id,
            $title,
            $english,
            array_values(array_unique(array_filter([$title, $english, ...$others], is_string(...)))),
            $text('media_type') ?? 'unknown',
            $text('start_date'),
            $text('end_date'),
            $text('status') === 'finished_airing',
            $status,
            is_int($watched) ? $watched : 0,
        );
    }

    /** @param array<array-key, mixed> $answer */
    private static function nextPage(array $answer): ?string
    {
        $paging = is_array($answer['paging'] ?? null) ? $answer['paging'] : [];
        $next = $paging['next'] ?? null;

        return is_string($next) && str_starts_with($next, self::API . '/') ? $next : null;
    }

    /** @return array<array-key, mixed>|FetchProblem */
    private function get(string $url, string $clientId, string $what): array|FetchProblem
    {
        try {
            $response = $this->http->request('GET', $url, [
                'headers' => ['X-MAL-CLIENT-ID' => $clientId, 'Accept' => 'application/json'],
                'timeout' => 30,
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface) {
            return new FetchProblem(
                "MyAnimeList did not answer for the $what",
                'Nothing, if it passes: the next fetch tries again.',
            );
        }
        if ($status === 401 || $status === 403) {
            return self::refused(
                "MyAnimeList answered HTTP $status for the $what"
                . ' (a private list, or the client id refused)',
            );
        }
        if ($status === 404) {
            return self::refused('MyAnimeList knows no such user');
        }
        if ($status !== 200) {
            return new FetchProblem(
                "MyAnimeList answered HTTP $status for the $what",
                'Nothing, if it passes: the next fetch tries again.',
            );
        }
        try {
            $answer = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new FetchProblem(
                "MyAnimeList answered no JSON for the $what",
                'If it keeps failing, MyAnimeList changed its API: the myanimelist adapter needs a look.',
            );
        }

        return is_array($answer) ? $answer : [];
    }

    /**
     * An entry as an item: its source id the entry and its version, its fields the entry now.
     *
     * @param array<array-key, mixed> $entry
     */
    private static function item(MyAnimeListList $list, array $entry): ?IncomingItem
    {
        $node = is_array($entry['node'] ?? null) ? $entry['node'] : [];
        $status = is_array($entry['list_status'] ?? null) ? $entry['list_status'] : [];
        $id = $node['id'] ?? null;
        $updatedAt = self::time($status['updated_at'] ?? null);
        if (!is_int($id) || $updatedAt === null) {
            return null;
        }
        $titles = is_array($node['alternative_titles'] ?? null) ? $node['alternative_titles'] : [];
        $anime = $list === MyAnimeListList::Anime;
        $title = is_string($node['title'] ?? null) ? $node['title'] : '';
        $fields = [
            'kind' => $list->value,
            'malId' => (string) $id,
            'title' => $title,
            'englishTitle' => is_string($titles['en'] ?? null) ? $titles['en'] : '',
            'mediaType' => is_string($node['media_type'] ?? null) ? $node['media_type'] : '',
            'status' => is_string($status['status'] ?? null) ? $status['status'] : '',
            'score' => self::number($status['score'] ?? null),
            'progress' => self::number($status[$anime ? 'num_episodes_watched' : 'num_chapters_read'] ?? null),
            'total' => self::number($node[$anime ? 'num_episodes' : 'num_chapters'] ?? null),
            'startDate' => is_string($status['start_date'] ?? null) ? $status['start_date'] : '',
            'finishDate' => is_string($status['finish_date'] ?? null) ? $status['finish_date'] : '',
            'timesAgain' => self::number($status[$anime ? 'num_times_rewatched' : 'num_times_reread'] ?? null),
            'updatedAt' => $updatedAt,
        ];

        return new IncomingItem(
            "$list->value:$id@$updatedAt",
            $title,
            "https://myanimelist.net/$list->value/$id",
            new DateTimeImmutable($updatedAt),
            array_map(
                static fn (string $value): array => [$value],
                array_filter($fields, static fn (string $value): bool => $value !== ''),
            ),
        );
    }

    /** The time as MyAnimeList gives it, made UTC with seconds (`2026-12-16T10:00:00+00:00`), or null. */
    private static function time(mixed $value): ?string
    {
        try {
            return is_string($value)
                ? new DateTimeImmutable($value)->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM)
                : null;
        } catch (Exception) {
            return null;
        }
    }

    private static function number(mixed $value): string
    {
        return is_int($value) ? (string) $value : '';
    }

    private static function refused(string $why): FetchProblem
    {
        return new FetchProblem(
            "MyAnimeList refused: $why",
            'Check the MyAnimeList connection (client id, username) on the Connections screen, and that your'
            . ' anime and manga lists are public on MyAnimeList.',
            true,
        );
    }
}
