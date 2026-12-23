<?php

declare(strict_types=1);

namespace App\Infrastructure\MangaUpdates;

use App\Domain\FetchProblem;
use App\Domain\MangaRelease;
use App\Domain\MangaSeries;
use App\Domain\MangaUpdates;
use Closure;
use Exception;
use JsonException;
use Safe\DateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;

/**
 * MangaUpdates' public API, without an account. Its terms (https://api.mangaupdates.com/) ask for a user agent that
 * names the app and how to reach it, and for at most 2 searches a second: a second passes before each request.
 */
final readonly class HttpMangaUpdates implements MangaUpdates
{
    private const string API = 'https://api.mangaupdates.com/v1/';
    private const string AGENT = 'personal-hub-sync/1.0 (+https://github.com/tkotosz/personal-hub-sync)';

    /** @param Closure(int): void $pause waits that many seconds */
    public function __construct(private HttpClientInterface $http, private Closure $pause)
    {
    }

    public function search(string $title): array|FetchProblem
    {
        $records = $this->records('series/search', ['search' => $title]);
        if ($records instanceof FetchProblem) {
            return $records;
        }
        $series = [];
        foreach ($records as [$record, $result]) {
            $id = $record['series_id'] ?? null;
            $name = self::text($record, 'title');
            $url = self::text($record, 'url');
            if (!is_int($id) || $name === '' || !str_starts_with($url, 'https://www.mangaupdates.com/')) {
                continue;
            }
            $year = (int) self::text($record, 'year');
            $foundAs = self::text($result, 'hit_title');
            $series[] = new MangaSeries(
                $id,
                $name,
                $foundAs === '' ? $name : $foundAs,
                self::text($record, 'type'),
                $year === 0 ? null : $year,
                $url,
            );
        }

        return $series;
    }

    public function releases(int $seriesId): array|FetchProblem
    {
        $records = $this->records('releases/search', [
            'search' => (string) $seriesId,
            'search_type' => 'series',
            'orderby' => 'date',
        ]);
        if ($records instanceof FetchProblem) {
            return $records;
        }
        $releases = [];
        foreach ($records as [$record]) {
            $id = $record['id'] ?? null;
            $added = is_array($record['time_added'] ?? null) ? self::text($record['time_added'], 'as_rfc3339') : '';
            try {
                $at = $added === '' ? null : new DateTimeImmutable($added);
            } catch (Exception) {
                $at = null;
            }
            if (!is_int($id) || $at === null) {
                continue;
            }
            $groups = [];
            foreach (is_array($record['groups'] ?? null) ? $record['groups'] : [] as $group) {
                $groups[] = is_array($group) ? self::text($group, 'name') : '';
            }
            $releases[] = new MangaRelease(
                $id,
                self::text($record, 'chapter'),
                array_values(array_filter($groups, static fn (string $name): bool => $name !== '')),
                $at,
            );
        }

        return $releases;
    }

    /**
     * @param array<string, string> $question
     * @return list<array{array<array-key, mixed>, array<array-key, mixed>}>|FetchProblem each result's record, and the
     *     result
     */
    private function records(string $path, array $question): array|FetchProblem
    {
        ($this->pause)(1);
        try {
            $response = $this->http->request('POST', self::API . $path, [
                'headers' => ['User-Agent' => self::AGENT, 'Accept' => 'application/json'],
                'json' => $question,
                'max_redirects' => 0,
                'timeout' => 15,
                'max_duration' => 30,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                return self::problem("MangaUpdates answered HTTP $status");
            }
            $answer = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface | JsonException) {
            return self::problem('MangaUpdates did not answer');
        }
        if (!is_array($answer) || !is_array($answer['results'] ?? null)) {
            return self::problem('MangaUpdates gave an answer without results');
        }
        $records = [];
        foreach ($answer['results'] as $result) {
            if (is_array($result) && is_array($result['record'] ?? null)) {
                $records[] = [$result['record'], $result];
            }
        }

        return $records;
    }

    private static function problem(string $message): FetchProblem
    {
        return new FetchProblem(
            $message,
            'Nothing, if it passes: the next fetch tries again. If it keeps failing, MangaUpdates may have changed its'
            . ' API or block the hub: the manga adapter needs a look.',
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string $name): string
    {
        $text = $data[$name] ?? null;

        return is_string($text) ? trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }
}
